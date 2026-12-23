<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Models\HelperHelpRequest;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Session;
use App\Models\SessionTakeover;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Client request (Dec 23): a Moderator may continue a live chat for the Helper and hand it back.
 * The Seeker is not told: messages show under the Helper's name. The record keeps the real sender (sender_id).
 * Chat only: in a call a Moderator listens and guides the Helper. One Moderator at a time per chat.
 */
class SessionTakeovers
{
    public function active(Session $session): ?SessionTakeover
    {
        $takeover = SessionTakeover::with('moderatorUser.moderator')->where('active_session_id', $session->id)->first();
        // A session that ended takes any takeover with it.
        if ($takeover && ! $session->fresh()?->isActive()) {
            $this->endFor($session);

            return null;
        }

        return $takeover;
    }

    /** Why this session cannot be taken over now, or null. */
    public function blocker(Session $session): ?string
    {
        return match (true) {
            ! $session->isActive() || ! $session->helper_accepted_at => 'Only a live chat can be taken over.',
            $session->session_type !== 'chat' => 'In a call, listen and guide the Helper instead. Calls cannot be taken over.',
            default => null,
        };
    }

    public function start(Session $session, User $moderator, string $reason): SessionTakeover
    {
        abort_unless($moderator->role === 'moderator' && $moderator->is_active, 403);
        try {
            return DB::transaction(function () use ($session, $moderator, $reason) {
                $session = Session::lockForUpdate()->findOrFail($session->id);
                if ($why = $this->blocker($session)) {
                    throw ValidationException::withMessages(['reason' => $why]);
                }
                if ($current = $this->active($session)) {
                    $who = $current->moderator_user_id === $moderator->id ? 'You are' : ($current->moderatorUser?->moderator?->full_name ?? 'Another Moderator').' is';
                    throw ValidationException::withMessages(['reason' => $who.' already continuing this chat.']);
                }
                $takeover = SessionTakeover::create(['session_id' => $session->id, 'moderator_user_id' => $moderator->id, 'reason' => mb_substr(trim($reason), 0, 300),
                    'started_at' => now(), 'active_session_id' => $session->id]);
                // A Helper's open request for help is answered by the takeover.
                HelperHelpRequest::where('active_session_id', $session->id)->update(['status' => HelperHelpRequest::ANSWERED, 'answered_by' => $moderator->id,
                    'answered_at' => now(), 'active_session_id' => null, 'updated_at' => now()]);
                SupportAudit::record('moderator_chat_takeover_started', $session, ['moderator_user_id' => $moderator->id, 'reason' => $takeover->reason]);
                if ($helperUser = $session->helper?->user_account_id) {
                    Notification::create(['user_account_id' => $helperUser, 'notification_type' => 'session', 'title' => 'A Moderator is continuing your chat',
                        'message' => ($moderator->moderator?->full_name ?? 'A Moderator').' is continuing this chat. You can read along; they will hand it back to you.',
                        'link' => '/helper/session/'.$session->id.'/chat']);
                }

                return $takeover;
            }, 3);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['reason' => 'Another Moderator just took over this chat. Refresh the page.']);
        }
    }

    public function send(Session $session, User $moderator, string $text): Message
    {
        return DB::transaction(function () use ($session, $moderator, $text) {
            $session = Session::lockForUpdate()->findOrFail($session->id);
            $takeover = $this->active($session);
            if (! $takeover || $takeover->moderator_user_id !== $moderator->id) {
                throw ValidationException::withMessages(['message' => 'You are not continuing this chat. Take it over first.']);
            }
            abort_unless($session->isActive(), 409, 'This chat has ended.');
            $message = Message::create(['session_id' => $session->id, 'sender_id' => $moderator->id, 'sender' => 'helper',
                'message_text' => trim($text), 'transcript' => trim($text), 'is_transcript' => true, 'transcript_generated_at' => now(),
                'sent_datetime' => now(), 'is_reviewed' => false]);
            DB::afterCommit(function () use ($message) {
                try {
                    broadcast(new MessageSent($message));
                } catch (\Throwable $e) {
                    report($e);
                }
            });

            return $message;
        });
    }

    /** Hand the chat back to the Helper. The Moderator who took over, or any Moderator if they are no longer active. */
    public function handBack(Session $session, User $moderator): void
    {
        DB::transaction(function () use ($session, $moderator) {
            $takeover = SessionTakeover::with('moderatorUser')->where('active_session_id', $session->id)->lockForUpdate()->first();
            if (! $takeover) {
                throw ValidationException::withMessages(['reason' => 'This chat is already back with the Helper.']);
            }
            abort_unless($takeover->moderator_user_id === $moderator->id || ! $takeover->moderatorUser?->is_active, 403, 'Only the Moderator continuing this chat can hand it back.');
            $takeover->update(['ended_at' => now(), 'active_session_id' => null]);
            SupportAudit::record('moderator_chat_takeover_ended', $session, ['moderator_user_id' => $moderator->id]);
            if ($helperUser = $session->helper?->user_account_id) {
                Notification::create(['user_account_id' => $helperUser, 'notification_type' => 'session', 'title' => 'Your chat is back with you',
                    'message' => 'The Moderator handed the chat back. You can reply to the Seeker again.', 'link' => '/helper/session/'.$session->id.'/chat']);
            }
        }, 3);
    }

    /** A session ending ends any takeover. */
    public function endFor(Session $session): void
    {
        SessionTakeover::where('active_session_id', $session->id)->update(['ended_at' => now(), 'active_session_id' => null, 'updated_at' => now()]);
        HelperHelpRequest::where('active_session_id', $session->id)->update(['status' => HelperHelpRequest::CLOSED, 'active_session_id' => null, 'updated_at' => now()]);
    }
}
