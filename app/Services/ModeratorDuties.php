<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\Moderator;
use App\Models\ModeratorDuty;
use App\Models\ModeratorPairing;
use App\Models\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moderator duty days, and who is responsible for a Helper right now:
 * the paired Moderator when on duty; the colleague covering an absent one; otherwise every Moderator on duty.
 */
class ModeratorDuties
{
    public function schedule(Moderator $moderator, string $date, string $start, string $end, ?ModeratorDuty $editing = null): ModeratorDuty
    {
        abort_unless($moderator->user?->is_active, 422, 'Choose an active Moderator.');
        if ($start === $end) {
            throw ValidationException::withMessages(['shift_end' => 'The duty must end at a different time than it starts.']);
        }
        try {
            return DB::transaction(function () use ($moderator, $date, $start, $end, $editing) {
                $clash = ModeratorDuty::where('moderator_id', $moderator->id)->whereDate('date', $date)
                    ->when($editing, fn ($q) => $q->whereKeyNot($editing->id))->lockForUpdate()->exists();
                if ($clash) {
                    throw ValidationException::withMessages(['date' => $moderator->full_name.' already has a duty on that day. Edit that duty instead.']);
                }
                $duty = $editing ?? new ModeratorDuty(['moderator_id' => $moderator->id, 'status' => ModeratorDuty::SCHEDULED, 'created_by' => auth()->id()]);
                $duty->fill(['moderator_id' => $moderator->id, 'date' => $date, 'shift_start' => $start, 'shift_end' => $end])->save();
                SupportAudit::record($editing ? 'moderator_duty_updated' : 'moderator_duty_scheduled', $duty, ['date' => $date]);
                if ($moderator->user_account_id !== auth()->id()) {
                    Notification::create(['user_account_id' => $moderator->user_account_id, 'notification_type' => 'schedule',
                        'title' => $editing ? 'Your duty was changed' : 'New duty scheduled',
                        'message' => 'Duty on '.Carbon::parse($date)->format('M d, Y').', '.$duty->label().' (Philippine Time).', 'link' => '/moderator/schedules']);
                }

                return $duty;
            }, 3);
        } catch (QueryException $e) {
            // Two people scheduling the same Moderator for the same day: the unique index keeps one.
            throw ValidationException::withMessages(['date' => $moderator->full_name.' already has a duty on that day. Refresh the page.']);
        }
    }

    /** Mark a Moderator absent for a duty day, optionally naming a covering colleague. */
    public function markAbsent(ModeratorDuty $duty, ?int $coverId, ?string $note): ModeratorDuty
    {
        return DB::transaction(function () use ($duty, $coverId, $note) {
            $duty = ModeratorDuty::lockForUpdate()->findOrFail($duty->id);
            if ($duty->status === ModeratorDuty::ABSENT) {
                throw ValidationException::withMessages(['cover_moderator_id' => 'This duty is already marked absent.']);
            }
            $cover = $coverId ? Moderator::with('user')->find($coverId) : null;
            if ($coverId && (! $cover || ! $cover->user?->is_active || $cover->id === $duty->moderator_id)) {
                throw ValidationException::withMessages(['cover_moderator_id' => 'Choose another active Moderator to cover.']);
            }
            $duty->update(['status' => ModeratorDuty::ABSENT, 'cover_moderator_id' => $cover?->id, 'absence_note' => $note ? mb_substr(trim($note), 0, 300) : null]);
            SupportAudit::record('moderator_marked_absent', $duty, ['cover_moderator_id' => $cover?->id]);
            if ($cover) {
                Notification::create(['user_account_id' => $cover->user_account_id, 'notification_type' => 'schedule', 'title' => 'You are covering a colleague',
                    'message' => 'You cover '.$duty->moderator->full_name.'\'s Helpers on '.$duty->date->format('M d, Y').', '.$duty->label().'.', 'link' => '/moderator/my-helpers']);
            }

            return $duty;
        }, 3);
    }

    /** Moderators on duty at the given time (active accounts), including colleagues covering an absent Moderator. */
    public function onDuty(?Carbon $at = null): Collection
    {
        $at ??= now();
        $local = $at->copy()->timezone('Asia/Manila');
        $duties = ModeratorDuty::with('moderator.user', 'cover.user')
            ->whereDate('date', '>=', $local->copy()->subDay()->toDateString())->whereDate('date', '<=', $local->toDateString())->get()
            ->filter(fn (ModeratorDuty $duty) => $duty->coversNow($at));

        return $duties->map(fn (ModeratorDuty $duty) => $duty->status === ModeratorDuty::ABSENT ? $duty->cover : $duty->moderator)
            ->filter(fn (?Moderator $moderator) => $moderator && $moderator->user?->is_active)->unique('id')->values();
    }

    /** Who answers for this Helper now. Never empty while any Moderator account is active. */
    public function responsibleFor(Helper $helper, ?Carbon $at = null): Collection
    {
        $at ??= now();
        $onDuty = $this->onDuty($at);
        $paired = app(ModeratorPairings::class)->currentFor($helper)?->moderator;
        if ($paired && $onDuty->contains('id', $paired->id)) {
            return collect([$paired]);
        }
        if ($paired) {
            $local = $at->copy()->timezone('Asia/Manila');
            $absent = ModeratorDuty::with('cover.user')->where('moderator_id', $paired->id)->where('status', ModeratorDuty::ABSENT)
                ->whereDate('date', '>=', $local->copy()->subDay()->toDateString())->whereDate('date', '<=', $local->toDateString())->get()
                ->first(fn (ModeratorDuty $duty) => $duty->coversNow($at) && $duty->cover?->user?->is_active);
            if ($absent) {
                return collect([$absent->cover]);
            }
        }
        if ($onDuty->isNotEmpty()) {
            return $onDuty;
        }
        // Nobody on duty: the paired Moderator, or every active Moderator, so a request never goes unseen.
        return $paired && $paired->user?->is_active ? collect([$paired])
            : Moderator::with('user')->whereHas('user', fn ($q) => $q->where('is_active', true))->get();
    }

    /** The paired Moderator's duty end on the given day, or the end of that day when no duty is set. */
    public function dutyEndFor(?Moderator $moderator, Carbon $at): Carbon
    {
        $local = $at->copy()->timezone('Asia/Manila');
        $duty = $moderator ? ModeratorDuty::where('moderator_id', $moderator->id)->whereDate('date', '>=', $local->copy()->subDay()->toDateString())->whereDate('date', '<=', $local->toDateString())->get()
            ->first(fn (ModeratorDuty $duty) => $duty->coversNow($at)) : null;

        return $duty ? $duty->window()[1] : $local->copy()->endOfDay();
    }

    public function pairedHelpers(Moderator $moderator): Collection
    {
        return ModeratorPairing::current()->where('moderator_id', $moderator->id)->with('helper.user')->get()->pluck('helper')->filter()->values();
    }
}
