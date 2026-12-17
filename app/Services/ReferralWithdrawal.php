<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A Seeker withdrawing a referral.
 *
 * Non-emergency: the referral becomes "Withdrawn by Seeker" at once.
 * Emergency: it waits in "withdrawal_review" until the Professional or a Moderator records a
 * safety assessment; a safety concern opens an emergency case, then the referral is withdrawn.
 * The record is kept, but history shows only the referral ID, referral date, withdrawal date and status.
 */
class ReferralWithdrawal
{
    public const REMIND_AFTER_MINUTES = 15;

    public const OUTCOME_NO_RISK = 'no_immediate_risk';

    public const OUTCOME_CONCERN = 'safety_concern';

    public const OUTCOMES = [
        self::OUTCOME_NO_RISK => 'No immediate risk',
        self::OUTCOME_CONCERN => 'Safety concern',
    ];

    /** Call inside the transaction that holds the referral lock. */
    public function withdraw(Referral $referral): void
    {
        $review = $referral->needsSafetyReviewOnWithdrawal();
        $referral->update([
            'help_seeker_consent' => false,
            'status' => $review ? Referral::STATUS_WITHDRAWAL_REVIEW : Referral::STATUS_WITHDRAWN,
            'withdrawn_at' => now(),
            'closed_date' => $review ? null : now(),
            'closure_notes' => 'Help Seeker withdrew referral consent.',
        ]);
        app(SupervisionVersions::class)->record($referral, 'Help Seeker withdrew referral authorization');
        [$cancelled, $transferTo] = $this->closeProfessionalWork($referral);
        SupportAudit::record($review ? 'referral_withdrawal_review_requested' : 'referral_withdrawn', $referral, ['cancelled_appointments' => $cancelled]);

        $id = '#'.$referral->id;
        if ($review) {
            $this->notifySeeker($referral, 'Withdrawal received: safety check first',
                'You asked to withdraw referral '.$id.'. Because it was an emergency referral, a Professional or Moderator will check on your safety before it closes. If you are in danger now, call 911 or a crisis hotline.');
            $this->notifyProfessionals([$referral->professional_id], 'Urgent: safety review for a withdrawn referral',
                'The Seeker withdrew emergency referral '.$id.'. Assess their safety now and record the outcome before the referral closes.',
                '/professional/withdrawals/'.$referral->id);
            $this->notifyProfessionals($transferTo, 'Referral withdrawn by Seeker',
                'The Seeker withdrew referral '.$id.'. The transfer was cancelled.', '/professional/referrals');
            $this->notifyModerators($referral, 'Urgent: safety review for a withdrawn referral',
                'The Seeker withdrew emergency referral '.$id.'. Assess their safety now and record the outcome before the referral closes.');
            $this->notifyAdvisers($referral, 'Emergency referral withdrawn: safety review',
                'The Seeker withdrew emergency referral '.$id.'. The Professional or a Moderator is assessing their safety before it closes.');

            return;
        }
        $this->notifySeeker($referral, 'Referral withdrawn',
            'You withdrew referral '.$id.'. No further professional action will be taken. Peer support, self-help and crisis hotlines are still available.');
        $this->notifyProfessionals([$referral->professional_id], 'Referral withdrawn by Seeker',
            'The Seeker withdrew referral '.$id.'. It is closed and you no longer have access to the case.'.($cancelled ? ' Upcoming appointments were cancelled.' : ''),
            '/professional/withdrawals/'.$referral->id);
        $this->notifyProfessionals($transferTo, 'Referral withdrawn by Seeker',
            'The Seeker withdrew referral '.$id.'. The transfer was cancelled.', '/professional/referrals');
        $this->notifyAdvisers($referral, 'Referral withdrawn by Seeker', 'The Seeker withdrew referral '.$id.'. Further professional access is blocked.');
    }

    /** The assigned Professional or any active Moderator may record the review; the first one completes it. */
    public function canReview(?User $user, Referral $referral): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }
        if ($user->role === 'moderator') {
            return true;
        }

        return $user->role === 'professional' && $referral->professional_id
            && (int) $user->psychologyProfessional?->id === (int) $referral->professional_id;
    }

    /** Returns null when done, or a message saying why it was not recorded. */
    public function recordSafetyReview(Referral $referral, User $user, string $outcome, string $notes): ?string
    {
        abort_unless(isset(self::OUTCOMES[$outcome]), 422);

        return DB::transaction(function () use ($referral, $user, $outcome, $notes) {
            $referral = Referral::with('session.seeker')->lockForUpdate()->findOrFail($referral->id);
            if (! $referral->awaitingWithdrawalReview()) {
                return 'This safety review was already recorded'.($referral->withdrawal_reviewed_at ? ' on '.$referral->withdrawal_reviewed_at->format('M j, Y g:i A') : '').'.';
            }
            if (! $this->canReview($user, $referral)) {
                return 'Only the assigned Professional or a Moderator can record this safety review.';
            }
            $alertId = null;
            if ($outcome === self::OUTCOME_CONCERN && $referral->session?->seeker) {
                $alertId = app(EmergencyEscalationService::class)->escalateEmergency($referral->session, $referral->session->seeker, [
                    'reason' => 'Safety review after the Seeker withdrew referral #'.$referral->id.': '.trim($notes),
                    'rule_code' => 'withdrawal_safety_review', 'preserve_classification' => true, 'fresh_report' => true, 'referral_id' => $referral->id,
                ])->id;
            }
            $referral->update([
                'status' => Referral::STATUS_WITHDRAWN,
                'closed_date' => now(),
                'withdrawal_review_outcome' => $outcome,
                'withdrawal_review_notes' => trim($notes),
                'withdrawal_reviewed_at' => now(),
                'withdrawal_reviewed_by' => $user->id,
            ]);
            SupportAudit::record('referral_withdrawal_safety_reviewed', $referral, ['outcome' => $outcome, 'emergency_alert_id' => $alertId, 'role' => $user->role]);

            $id = '#'.$referral->id;
            $this->notifySeeker($referral, 'Referral withdrawn',
                'Your withdrawal of referral '.$id.' is complete. Peer support, self-help and crisis hotlines are still available.');
            $done = 'The safety review for withdrawn referral '.$id.' was recorded ('.self::OUTCOMES[$outcome].').'
                .($alertId ? ' Emergency case #'.$alertId.' was opened.' : ' The referral is now closed.');
            $this->notifyProfessionals([$referral->professional_id], 'Referral withdrawn by Seeker', $done, '/professional/withdrawals/'.$referral->id, $user->id);
            $this->notifyModerators($referral, 'Withdrawal safety review recorded', $done, $user->id);
            $this->notifyAdvisers($referral, 'Referral withdrawn by Seeker', $done);

            return null;
        });
    }

    /** Scheduled: remind the Moderators about safety reviews still waiting after 15 minutes. Returns how many were sent. */
    public function remindPending(): int
    {
        $sent = 0;
        Referral::where('status', Referral::STATUS_WITHDRAWAL_REVIEW)
            ->where('withdrawn_at', '<=', now()->subMinutes(self::REMIND_AFTER_MINUTES))
            ->where(fn ($q) => $q->whereNull('withdrawal_reminded_at')->orWhere('withdrawal_reminded_at', '<=', now()->subMinutes(self::REMIND_AFTER_MINUTES)))
            ->eachById(function (Referral $referral) use (&$sent) {
                DB::transaction(function () use ($referral, &$sent) {
                    $fresh = Referral::lockForUpdate()->find($referral->id);
                    if (! $fresh || ! $fresh->awaitingWithdrawalReview()) {
                        return;
                    }
                    $fresh->forceFill(['withdrawal_reminded_at' => now()])->save();
                    $minutes = (int) $fresh->withdrawn_at->diffInMinutes(now());
                    $this->notifyModerators($fresh, 'Reminder: withdrawal safety review waiting',
                        'Emergency referral #'.$fresh->id.' was withdrawn '.$minutes.' minutes ago and its safety review is not recorded yet. Assess the Seeker\'s safety now.');
                    $sent++;
                });
            });

        return $sent;
    }

    /**
     * Appointments that have not ended are cancelled and a pending transfer is cancelled.
     *
     * @return array{0:int,1:array<int>} cancelled appointments, Professionals a transfer was waiting on
     */
    private function closeProfessionalWork(Referral $referral): array
    {
        $transferTo = [];
        $cancelled = 0;
        foreach (ReferralAppointment::where('referral_id', $referral->id)->where('status', 'scheduled')->where('ends_at', '>', now())->lockForUpdate()->get() as $appointment) {
            $appointment->update(['status' => 'cancelled']);
            SupportAudit::record('appointment_cancelled_consent_withdrawn', $appointment, ['referral_id' => $referral->id]);
            $cancelled++;
        }
        foreach (DB::table('referral_professional_transfers')->where('referral_id', $referral->id)->where('status', 'pending')->lockForUpdate()->get() as $transfer) {
            DB::table('referral_professional_transfers')->where('id', $transfer->id)->update(['status' => 'cancelled', 'responded_at' => now(), 'updated_at' => now()]);
            $transferTo[] = (int) $transfer->to_professional_id;
        }

        return [$cancelled, $transferTo];
    }

    private function notifySeeker(Referral $referral, string $title, string $message): void
    {
        if ($userId = $referral->session?->seeker?->user_account_id) {
            $this->send($userId, $title, $message, '/seeker/referrals');
        }
    }

    /** @param array<int|null> $professionalIds */
    private function notifyProfessionals(array $professionalIds, string $title, string $message, string $link, ?int $except = null): void
    {
        foreach (PsychologyProfessional::whereIn('id', array_unique(array_filter($professionalIds)))->with('user')->get() as $professional) {
            if ($professional->user?->is_active && (int) $professional->user_account_id !== (int) $except) {
                $this->send($professional->user_account_id, $title, $message, $link);
            }
        }
    }

    private function notifyModerators(Referral $referral, string $title, string $message, ?int $except = null): void
    {
        foreach (User::where('role', 'moderator')->where('is_active', true)->where('id', '!=', (int) $except)->pluck('id') as $userId) {
            $this->send($userId, $title, $message, '/moderator/referral-withdrawals', 'fa-triangle-exclamation');
        }
    }

    /** The referral's Adviser and the Adviser coordinating an open emergency on the session. */
    private function notifyAdvisers(Referral $referral, string $title, string $message): void
    {
        $ids = [$referral->adviser?->user_account_id];
        foreach ($referral->session?->openEmergencyCases()->with('adviser')->get() ?? [] as $alert) {
            $ids[] = $alert->adviser?->user_account_id;
        }
        foreach (User::whereIn('id', array_unique(array_filter($ids)))->where('is_active', true)->pluck('id') as $userId) {
            $this->send($userId, $title, $message, '/adviser/referral/'.$referral->id);
        }
    }

    private function send(int $userId, string $title, string $message, string $link, string $icon = 'fa-circle-xmark'): void
    {
        Notification::create(['user_account_id' => $userId, 'title' => $title, 'message' => $message,
            'notification_type' => 'referral', 'type_icon' => $icon, 'link' => $link]);
    }
}
