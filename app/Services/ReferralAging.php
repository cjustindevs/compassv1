<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Referral;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Referral Aging (COMPASS paper, Core module). A referral that waits on staff longer than the
 * turnaround period is overdue; the people who must act are reminded once a day until it moves on.
 *
 *  - Waiting for Adviser review        -> the referral's Adviser
 *  - Waiting for an Adviser assignment -> active Moderators and Administrators
 *  - Waiting for the Professional      -> the assigned Professional and the Adviser
 *
 * Consent stages wait on the Help Seeker, not staff, so they are never reminded about.
 */
class ReferralAging
{
    public const SETTING = 'referral_turnaround_days';

    public const DEFAULT_DAYS = 3;

    public const MIN_DAYS = 1;

    public const MAX_DAYS = 30;

    public const WAITING_ON_STAFF = [
        Referral::STATUS_PENDING_ADVISER,
        Referral::STATUS_PENDING_ADVISER_ASSIGNMENT,
        Referral::STATUS_PENDING_PROFESSIONAL,
    ];

    public function turnaroundDays(): int
    {
        $days = (int) SystemSetting::get(self::SETTING, self::DEFAULT_DAYS);

        return max(self::MIN_DAYS, min(self::MAX_DAYS, $days ?: self::DEFAULT_DAYS));
    }

    public function waitingSince(Referral $referral): ?CarbonInterface
    {
        return $referral->stage_started_at ?? $referral->referral_date ?? $referral->created_at;
    }

    /** Whole days past the turnaround period, or null when the referral is not overdue. */
    public function overdueDays(Referral $referral): ?int
    {
        if (! in_array($referral->status, self::WAITING_ON_STAFF, true) || ! ($since = $this->waitingSince($referral))) {
            return null;
        }
        $due = $since->copy()->addDays($this->turnaroundDays());

        return now()->greaterThanOrEqualTo($due) ? (int) floor($due->diffInDays(now(), true)) : null;
    }

    public function isOverdue(Referral $referral): bool
    {
        return $this->overdueDays($referral) !== null;
    }

    /** Label for list badges, e.g. "Overdue" or "Overdue 2 days". */
    public function label(Referral $referral): ?string
    {
        $days = $this->overdueDays($referral);
        if ($days === null) {
            return null;
        }

        return $days < 1 ? 'Overdue' : 'Overdue '.$days.' '.($days === 1 ? 'day' : 'days');
    }

    /** Send the daily reminders. Returns how many referrals were reminded about. */
    public function run(): int
    {
        $cutoff = now()->subDays($this->turnaroundDays());
        $count = 0;

        Referral::query()->whereIn('status', self::WAITING_ON_STAFF)
            ->where(fn ($q) => $q->where('stage_started_at', '<=', $cutoff)
                ->orWhere(fn ($q) => $q->whereNull('stage_started_at')->where('created_at', '<=', $cutoff)))
            ->eachById(function (Referral $row) use (&$count) {
                DB::transaction(function () use ($row, &$count) {
                    $referral = Referral::lockForUpdate()->find($row->id);
                    if (! $referral || ! $this->isOverdue($referral) || ! $this->due($referral)) {
                        return;
                    }
                    $this->remind($referral);
                    $referral->forceFill(['aging_reminded_at' => now(), 'aging_reminder_stage' => $referral->status])->saveQuietly();
                    SupportAudit::record('referral_overdue_reminder', $referral, ['status' => $referral->status, 'overdue_days' => $this->overdueDays($referral)]);
                    $count++;
                });
            });

        return $count;
    }

    /** Not reminded yet in this stage, or the last reminder was a day or more ago. */
    private function due(Referral $referral): bool
    {
        return $referral->aging_reminder_stage !== $referral->status
            || ! $referral->aging_reminded_at
            || $referral->aging_reminded_at->lessThanOrEqualTo(now()->subDay());
    }

    private function remind(Referral $referral): void
    {
        $waited = $this->waitingSince($referral)?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE) ?? 'a while';
        $ref = 'Referral #'.$referral->id;

        if ($referral->status === Referral::STATUS_PENDING_ADVISER) {
            $this->notify($referral->adviser?->user_account_id, 'Referral review overdue',
                $ref.' has waited '.$waited.' for your review. Please review it.', '/adviser/referral/'.$referral->id);

            return;
        }

        if ($referral->status === Referral::STATUS_PENDING_ADVISER_ASSIGNMENT) {
            foreach (User::whereIn('role', ['moderator', 'admin'])->where('is_active', true)->pluck('id') as $userId) {
                $this->notify($userId, 'Referral still needs an Adviser',
                    $ref.' has waited '.$waited.' for an Adviser assignment.', '/moderator/referrals/unassigned');
            }

            return;
        }

        $this->notify($referral->professional?->user_account_id, 'Referral response overdue',
            $ref.' has waited '.$waited.' for your response. Accept or decline it.', '/professional/referral/'.$referral->id);
        $this->notify($referral->adviser?->user_account_id, 'Referral waiting on the Professional',
            $ref.' has waited '.$waited.' for the assigned Professional. Follow up or reassign it.', '/adviser/referral/'.$referral->id);
    }

    private function notify(?int $userId, string $title, string $message, string $link): void
    {
        if (! $userId) {
            return;
        }
        Notification::create(['user_account_id' => $userId, 'title' => $title, 'message' => $message,
            'notification_type' => 'referral', 'type_icon' => 'REF', 'link' => $link]);
    }
}
