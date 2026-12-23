<?php

namespace App\Services;

use App\Models\HelperHelpRequest;
use App\Models\Notification;
use App\Models\Session;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ask Moderator for help: the Helper's paired Moderator (or whoever covers) is alerted; the first Moderator to answer takes it. */
class HelperHelpRequests
{
    public function open(Session $session): ?HelperHelpRequest
    {
        return HelperHelpRequest::with('answeredBy.moderator')->where('active_session_id', $session->id)->first();
    }

    public function ask(Session $session, ?string $message): HelperHelpRequest
    {
        abort_unless($session->isActive() && $session->helper_accepted_at, 409, 'You can ask for help during a live session.');
        try {
            $request = DB::transaction(function () use ($session, $message) {
                Session::whereKey($session->id)->lockForUpdate()->first();
                if ($open = $this->open($session)) {
                    return $open;
                }

                return HelperHelpRequest::create(['session_id' => $session->id, 'helper_id' => $session->helper_id,
                    'message' => $message ? mb_substr(trim($message), 0, 300) : null, 'status' => HelperHelpRequest::OPEN, 'active_session_id' => $session->id]);
            }, 3);
        } catch (QueryException $e) {
            return $this->open($session) ?? throw $e;
        }
        if ($request->wasRecentlyCreated) {
            SupportAudit::record('helper_asked_moderator_for_help', $session, ['help_request_id' => $request->id]);
            foreach (app(ModeratorDuties::class)->responsibleFor($session->helper) as $moderator) {
                Notification::create(['user_account_id' => $moderator->user_account_id, 'notification_type' => 'session',
                    'title' => $session->helper->full_name.' asked for help',
                    'message' => ($request->message ? '"'.$request->message.'" ' : '').'Open the live session to guide them or continue the chat.',
                    'link' => '/moderator/live/'.$session->id, 'popup_event_key' => 'help-request:'.$request->id]);
            }
        }

        return $request;
    }

    /** The first Moderator to answer takes the request; a second sees who already did. */
    public function answer(Session $session, User $moderator): HelperHelpRequest
    {
        return DB::transaction(function () use ($session, $moderator) {
            $request = HelperHelpRequest::where('active_session_id', $session->id)->lockForUpdate()->first();
            if (! $request) {
                $last = HelperHelpRequest::with('answeredBy.moderator')->where('session_id', $session->id)->latest('id')->first();
                throw ValidationException::withMessages(['help' => $last?->answeredBy ? ($last->answeredBy->moderator?->full_name ?? 'Another Moderator').' already answered this request.' : 'There is no open request for help.']);
            }
            $request->update(['status' => HelperHelpRequest::ANSWERED, 'answered_by' => $moderator->id, 'answered_at' => now(), 'active_session_id' => null]);
            Notification::create(['user_account_id' => $session->helper->user_account_id, 'notification_type' => 'session', 'title' => 'A Moderator is with you',
                'message' => ($moderator->moderator?->full_name ?? 'A Moderator').' is watching your session and will guide you.', 'link' => '/helper/session/'.$session->id.'/chat']);
            SupportAudit::record('moderator_answered_help_request', $session, ['help_request_id' => $request->id]);

            return $request;
        }, 3);
    }
}
