<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Referral;
use App\Models\ReferralMessage;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Panel, Dec 23: when a referral waits on the Seeker (their consent, or a reply to the Professional), the Seeker
 * is reminded once a day. After twice the referral turnaround days without an answer, the referral goes back
 * to the Adviser, who decides what to do, and the Seeker is told.
 */
class SeekerNoAnswer
{
    public const CONSENT_STAGES = [Referral::STATUS_PENDING_CONSENT, Referral::STATUS_CONSENT_REQUESTED];
    public const ACTIVE_STAGES = [Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS];

    /** Since when the referral waits on the Seeker, or null when it does not. */
    public function waitingSince(Referral $referral): ?Carbon
    {
        $since = null;
        if (in_array($referral->status, self::CONSENT_STAGES, true)) {
            $since = $referral->stage_started_at ?? $referral->referral_date ?? $referral->created_at;
        } elseif (in_array($referral->status, self::ACTIVE_STAGES, true)) {
            $lastSeeker = ReferralMessage::where('referral_id', $referral->id)->where('sender_role', 'seeker')->max('id') ?? 0;
            $since = ReferralMessage::where('referral_id', $referral->id)->where('sender_role', 'professional')->where('id', '>', $lastSeeker)->min('created_at');
            $since = $since ? Carbon::parse($since) : null;
        }
        if ($since && $referral->seeker_wait_reset_at && $referral->seeker_wait_reset_at->gt($since)) {
            $since = $referral->seeker_wait_reset_at;
        }

        return $since ? Carbon::instance($since) : null;
    }

    public function limitDays(): int
    {
        return 2 * app(ReferralAging::class)->turnaroundDays();
    }

    public function run(): array
    {
        $reminded = 0;
        $returned = 0;
        Referral::with('session.seeker', 'adviser', 'professional')->whereIn('status', array_merge(self::CONSENT_STAGES, self::ACTIVE_STAGES))
            ->whereNull('seeker_no_answer_at')->eachById(function (Referral $referral) use (&$reminded, &$returned) {
                $since = $this->waitingSince($referral);
                $seekerUser = $referral->session?->seeker?->user_account_id;
                if (! $since || ! $seekerUser) {
                    return;
                }
                $consent = in_array($referral->status, self::CONSENT_STAGES, true);
                if (now()->gte($since->copy()->addDays($this->limitDays()))) {
                    // Conditional update: two runs at once return it only once.
                    if (! Referral::whereKey($referral->id)->whereNull('seeker_no_answer_at')->update(['seeker_no_answer_at' => now()])) {
                        return;
                    }
                    $returned++;
                    SupportAudit::record('referral_returned_no_seeker_answer', $referral, ['waiting_since' => $since->toIso8601String()]);
                    foreach (array_filter([$referral->adviser?->user_account_id, $consent ? null : $referral->professional?->user_account_id]) as $staff) {
                        Notification::create(['user_account_id' => $staff, 'notification_type' => 'referral', 'title' => 'No answer from the Seeker',
                            'message' => 'The Seeker has not answered for '.$this->limitDays().' days. The Adviser decides the next step.',
                            'link' => $staff === $referral->adviser?->user_account_id ? '/adviser/referral/'.$referral->id : '/professional/referral/'.$referral->id.'#messages-'.$referral->id]);
                    }
                    Notification::create(['user_account_id' => $seekerUser, 'notification_type' => 'referral', 'title' => 'Your Adviser will follow up',
                        'message' => 'We have not heard from you, so your Adviser will check in about your referral. You can still answer on your referral page.', 'link' => '/seeker/referrals']);

                    return;
                }
                if (now()->gte($since->copy()->addDay()) && (! $referral->seeker_reminded_at || $referral->seeker_reminded_at->lte(now()->subDay()))) {
                    if (! Referral::whereKey($referral->id)->where(fn ($q) => $q->whereNull('seeker_reminded_at')->orWhere('seeker_reminded_at', '<=', now()->subDay()))
                        ->update(['seeker_reminded_at' => now()])) {
                        return;
                    }
                    $reminded++;
                    Notification::create(['user_account_id' => $seekerUser, 'notification_type' => 'referral',
                        'title' => $consent ? 'Your referral needs your answer' : 'Your Professional is waiting for your reply',
                        'message' => $consent ? 'Open your referral to give or decline consent.' : 'Open your referral to read and answer the message.', 'link' => '/seeker/referrals']);
                }
            });

        return ['reminded' => $reminded, 'returned' => $returned];
    }

    /** The Adviser keeps waiting: the clock starts again from now. */
    public function keepWaiting(Referral $referral, User $adviser): void
    {
        Referral::whereKey($referral->id)->update(['seeker_no_answer_at' => null, 'seeker_reminded_at' => null, 'seeker_wait_reset_at' => now()]);
        SupportAudit::record('referral_no_answer_keep_waiting', $referral, ['adviser_user_id' => $adviser->id]);
    }
}
