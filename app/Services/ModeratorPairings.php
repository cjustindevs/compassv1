<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\Moderator;
use App\Models\ModeratorPairing;
use App\Models\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Panel, Dec 23: each Helper is paired with one Moderator for the semester. A Moderator has at most 10 Helpers.
 * A pairing ends at the semester end or when either account is deactivated. Moderators pair; Advisers read.
 */
class ModeratorPairings
{
    public function pair(Helper $helper, Moderator $moderator, string $semester, string $endsOn): ModeratorPairing
    {
        $this->endStale();
        if (! $helper->user?->is_active) {
            throw ValidationException::withMessages(['helper_id' => 'Choose an active Helper.']);
        }
        if (! $moderator->user?->is_active) {
            throw ValidationException::withMessages(['moderator_id' => 'Choose an active Moderator.']);
        }
        try {
            return DB::transaction(function () use ($helper, $moderator, $semester, $endsOn) {
                // Lock the Moderator first: two pairings at once cannot both take the 10th place.
                Moderator::whereKey($moderator->id)->lockForUpdate()->first();
                $current = ModeratorPairing::current()->where('helper_id', $helper->id)->with('moderator')->lockForUpdate()->first();
                if ($current) {
                    throw ValidationException::withMessages(['helper_id' => $helper->full_name.' is already paired with '.($current->moderator?->full_name ?? 'a Moderator').'. End that pairing first.']);
                }
                if (ModeratorPairing::current()->where('moderator_id', $moderator->id)->count() >= ModeratorPairing::MAX_HELPERS) {
                    throw ValidationException::withMessages(['moderator_id' => $moderator->full_name.' already has '.ModeratorPairing::MAX_HELPERS.' Helpers, the most a Moderator can have.']);
                }
                $pairing = ModeratorPairing::create(['moderator_id' => $moderator->id, 'helper_id' => $helper->id, 'semester' => trim($semester),
                    'starts_on' => now('Asia/Manila')->toDateString(), 'ends_on' => $endsOn, 'active_helper_id' => $helper->id, 'created_by' => auth()->id()]);
                SupportAudit::record('moderator_pairing_created', $pairing, ['moderator_id' => $moderator->id, 'helper_id' => $helper->id]);
                Notification::create(['user_account_id' => $helper->user_account_id, 'notification_type' => 'system', 'title' => 'Your Moderator for this semester',
                    'message' => $moderator->full_name.' is your Moderator until '.$pairing->ends_on->format('M d, Y').'. Use Ask Moderator for help in a session if you need them.', 'link' => '/helper/dashboard']);
                if ($moderator->user_account_id !== auth()->id()) {
                    Notification::create(['user_account_id' => $moderator->user_account_id, 'notification_type' => 'system', 'title' => 'New Helper paired with you',
                        'message' => $helper->full_name.' is paired with you until '.$pairing->ends_on->format('M d, Y').'.', 'link' => '/moderator/my-helpers']);
                }

                return $pairing;
            }, 3);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['helper_id' => $helper->full_name.' was just paired by someone else. Refresh the page.']);
        }
    }

    public function end(ModeratorPairing $pairing, string $reason): void
    {
        $ended = ModeratorPairing::whereKey($pairing->id)->whereNotNull('active_helper_id')
            ->update(['ended_at' => now(), 'end_reason' => mb_substr($reason, 0, 200), 'active_helper_id' => null, 'updated_at' => now()]);
        if ($ended) {
            SupportAudit::record('moderator_pairing_ended', $pairing, ['reason' => $reason]);
        }
    }

    /** End pairings past their semester end, and those whose Helper or Moderator account was deactivated. */
    public function endStale(): int
    {
        $count = 0;
        ModeratorPairing::current()->with('helper.user', 'moderator.user')->get()->each(function (ModeratorPairing $pairing) use (&$count) {
            $reason = match (true) {
                $pairing->ends_on->lt(now('Asia/Manila')->startOfDay()) => 'Semester ended',
                ! $pairing->helper?->user?->is_active => 'Helper account deactivated',
                ! $pairing->moderator?->user?->is_active => 'Moderator account deactivated',
                default => null,
            };
            if ($reason) {
                $this->end($pairing, $reason);
                $count++;
            }
        });

        return $count;
    }

    public function currentFor(Helper $helper): ?ModeratorPairing
    {
        return ModeratorPairing::current()->where('helper_id', $helper->id)->whereDate('ends_on', '>=', now('Asia/Manila')->toDateString())
            ->whereHas('moderator.user', fn ($q) => $q->where('is_active', true))->with('moderator.user')->first();
    }

    public function isPaired(Moderator $moderator, int $helperId): bool
    {
        return ModeratorPairing::current()->where('moderator_id', $moderator->id)->where('helper_id', $helperId)
            ->whereDate('ends_on', '>=', now('Asia/Manila')->toDateString())->exists();
    }
}
