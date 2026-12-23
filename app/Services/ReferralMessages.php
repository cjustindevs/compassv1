<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Referral;
use App\Models\ReferralMessage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Client, Dec 23: the referral's Professional and its Seeker can write to each other. Only those two read
 * the messages (stored encrypted); the Professional records any concern in their own notes.
 */
class ReferralMessages
{
    public const ONLINE_MINUTES = 5;

    public function participant(Referral $referral, User $user): ?string
    {
        if ($user->role === 'professional' && $referral->professional_id && $user->psychologyProfessional?->id === $referral->professional_id) {
            return 'professional';
        }
        if ($user->role === 'seeker' && $user->helpSeeker?->id === $referral->session?->seeker_id) {
            return 'seeker';
        }

        return null;
    }

    public function open(Referral $referral): bool
    {
        $seeker = $referral->session?->seeker;

        return $referral->professional_id && $referral->help_seeker_consent && in_array($referral->status, [Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS], true)
            && $seeker && app(ConsentService::class)->valid($seeker, 'referral', $referral->id);
    }

    /** The conversation for one of its two people; the other person's messages are marked read. */
    public function thread(Referral $referral, User $user): Collection
    {
        abort_unless($role = $this->participant($referral, $user), 403);
        ReferralMessage::where('referral_id', $referral->id)->where('sender_role', '!=', $role)->whereNull('read_at')->update(['read_at' => now()]);

        return ReferralMessage::where('referral_id', $referral->id)->orderBy('id')->get();
    }

    public function send(Referral $referral, User $user, string $body): ReferralMessage
    {
        $role = $this->participant($referral, $user);
        abort_unless($role, 403);

        return DB::transaction(function () use ($referral, $user, $role, $body) {
            $referral = Referral::with('professional', 'session.seeker')->lockForUpdate()->findOrFail($referral->id);
            if (! $this->open($referral)) {
                throw ValidationException::withMessages(['body' => 'Messages are closed for this referral.']);
            }
            $message = ReferralMessage::create(['referral_id' => $referral->id, 'sender_user_id' => $user->id, 'sender_role' => $role, 'body' => trim($body)]);
            // The Seeker answering ends any wait on them.
            if ($role === 'seeker') {
                $referral->update(['seeker_reminded_at' => null, 'seeker_no_answer_at' => null]);
            }
            SupportAudit::record('referral_message_sent', $message, ['referral_id' => $referral->id, 'sender_role' => $role]);
            $recipient = $role === 'seeker' ? $referral->professional?->user_account_id : $referral->session->seeker->user_account_id;
            if ($recipient) {
                Notification::create(['user_account_id' => $recipient, 'notification_type' => 'referral',
                    'title' => $role === 'seeker' ? 'New message from the Seeker' : 'New message from your Professional',
                    'message' => 'Open the referral to read it.', 'link' => $role === 'seeker' ? '/professional/referral/'.$referral->id.'#messages-'.$referral->id : '/seeker/referrals#messages-'.$referral->id]);
            }

            return $message;
        }, 3);
    }

    /** "Online now", "Last seen Dec 23, 4:10 PM" or "Not seen yet". */
    public static function presence(?User $user): string
    {
        $seen = $user?->last_seen_at;
        if (! $seen) {
            return 'Not seen yet';
        }

        return $seen->gte(now()->subMinutes(self::ONLINE_MINUTES)) ? 'Online now' : 'Last seen '.$seen->copy()->timezone('Asia/Manila')->format('M j, g:i A').' PHT';
    }
}
