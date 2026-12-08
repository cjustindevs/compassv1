<?php

namespace App\Services;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\Referral;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdviserAssignmentService
{
    /**
     * Adviser resignation (COMPASS paper 4.7): when an Administrator deactivates an Adviser, every
     * supervised Helper and every open referral of that Adviser moves to the chosen Adviser.
     * Returns [helpers moved, referrals moved].
     */
    public function handOver(Adviser $from, Adviser $to, string $reason): array
    {
        abort_if($from->id === $to->id, 422, 'Choose a different adviser.');

        return DB::transaction(function () use ($from, $to, $reason) {
            $advisers = Adviser::whereIn('id', [$from->id, $to->id])->orderBy('id')->lockForUpdate()->get();
            $target = $advisers->firstWhere('id', $to->id);
            if (! $target?->user?->is_active || $target->user->role !== 'adviser') {
                throw ValidationException::withMessages(['replacement_adviser_id' => 'Choose an active Adviser.']);
            }
            $helpers = Helper::where('adviser_id', $from->id)->orderBy('id')->lockForUpdate()->get();
            if (Helper::where('adviser_id', $to->id)->count() + $helpers->count() > \App\Support\ProgramRules::helpersPerAdviser()) {
                throw ValidationException::withMessages(['replacement_adviser_id' => $target->full_name.' does not have room for '.$helpers->count().' more Helpers (maximum '.\App\Support\ProgramRules::helpersPerAdviser().').']);
            }
            foreach ($helpers as $helper) {
                $helper->assignmentReason = $reason;
                $helper->update(['adviser_id' => $to->id]);
                SupportAudit::record('helper_supervision_transferred', $helper, ['previous_adviser_id' => $from->id, 'adviser_id' => $to->id, 'reason' => $reason]);
                if ($helper->user_account_id) {
                    Notification::create(['user_account_id' => $helper->user_account_id, 'title' => 'New Adviser', 'notification_type' => 'system',
                        'message' => $target->full_name.' is now your Adviser.', 'link' => '/helper/dashboard']);
                }
            }
            $referrals = Referral::where('adviser_id', $from->id)->whereNotIn('status', ['completed', 'closed', 'declined', 'cancelled'])->lockForUpdate()->get();
            foreach ($referrals as $referral) {
                $referral->update(['adviser_id' => $to->id]);
                SupportAudit::record('referral_supervision_transferred', $referral, ['previous_adviser_id' => $from->id, 'adviser_id' => $to->id, 'reason' => $reason]);
            }
            if ($helpers->isNotEmpty() || $referrals->isNotEmpty()) {
                Notification::create(['user_account_id' => $target->user_account_id, 'title' => 'Supervision handed over to you', 'notification_type' => 'system',
                    'message' => $from->full_name.' was deactivated. You now supervise '.$helpers->count().' '.($helpers->count() === 1 ? 'Helper' : 'Helpers').' and '.$referrals->count().' open '.($referrals->count() === 1 ? 'referral' : 'referrals').'.',
                    'link' => '/adviser/helpers']);
            }

            return [$helpers->count(), $referrals->count()];
        });
    }

    public function transfer(array $helperIds, int $targetId, string $reason): void
    {
        $actor = app(AdviserScope::class)->actor();
        abort_unless(trim($reason) !== '' && mb_strlen($reason) <= 1000, 422);
        abort_if($actor->id === $targetId, 422, 'Choose a different adviser.');
        DB::transaction(function () use ($actor, $helperIds, $targetId, $reason) {
            $advisers = Adviser::whereIn('id', [$actor->id, $targetId])->orderBy('id')->lockForUpdate()->get();
            $target = $advisers->firstWhere('id', $targetId);
            abort_unless($target && $target->user?->is_active && $target->user?->role === 'adviser', 422);
            $helpers = Helper::whereIn('id', $helperIds)->orderBy('id')->lockForUpdate()->get();
            abort_unless($helpers->count() === count(array_unique($helperIds)) && $helpers->isNotEmpty(), 422);
            abort_if($helpers->contains(fn ($helper) => $helper->adviser_id !== $actor->id), 403);
            if (Helper::where('adviser_id', $targetId)->count() + $helpers->count() > \App\Support\ProgramRules::helpersPerAdviser()) {
                throw ValidationException::withMessages(['adviser_id' => 'The receiving Adviser has insufficient supervision capacity (maximum '.\App\Support\ProgramRules::helpersPerAdviser().' Helpers).']);
            }
            foreach ($helpers as $helper) {
                $helper->assignmentReason=$reason;
                $helper->update(['adviser_id' => $targetId]);
                foreach (Referral::where('helper_id', $helper->id)->where('adviser_id', $actor->id)
                    ->whereNotIn('status', ['completed', 'closed', 'declined'])->lockForUpdate()->get() as $referral) {
                    $referral->update(['adviser_id' => $targetId]);
                    SupportAudit::record('referral_supervision_transferred', $referral, ['previous_adviser_id' => $actor->id, 'adviser_id' => $targetId, 'reason' => $reason]);
                }
                SupportAudit::record('helper_supervision_transferred', $helper, ['previous_adviser_id' => $actor->id, 'adviser_id' => $targetId, 'reason' => $reason]);
                foreach (array_unique([$helper->user_account_id, $target->user_account_id, $actor->user_account_id]) as $userId) {
                    Notification::create(['user_account_id' => $userId, 'title' => 'Supervision updated', 'message' => 'A Helper supervision assignment has changed.', 'notification_type' => 'system', 'link' => $userId === $helper->user_account_id ? '/helper/profile' : '/adviser/helpers']);
                }
            }
        }, 3);
    }
}
