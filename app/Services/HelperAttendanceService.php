<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\HelperAttendance;
use App\Models\HelperSchedule;
use App\Models\Session;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Panel, Dec 23: Helpers time in and time out of each duty. Late is more than 15 minutes after the start.
 * Open duties are timed out automatically at the shift end; a duty with no time in is Absent.
 * A Moderator verifies each duty, and only verified hours count in reports.
 */
class HelperAttendanceService
{
    /** The active duty a Helper can time in for now: from 30 minutes before the start until the end. */
    public function dutyForTimeIn(Helper $helper, ?Carbon $at = null): ?HelperSchedule
    {
        $at ??= now();
        $local = $at->copy()->timezone('Asia/Manila');

        return HelperSchedule::where('helper_id', $helper->id)->where('is_active', true)->whereNull('archived_at')
            ->whereDate('date', '>=', $local->copy()->subDay()->toDateString())->whereDate('date', '<=', $local->toDateString())
            ->orderBy('date')->orderBy('shift_start')->get()
            ->first(function (HelperSchedule $duty) use ($at) {
                [$start, $end] = HelperAttendance::shiftWindow($duty);

                return $at->gte($start->copy()->subMinutes(HelperAttendance::EARLY_TIME_IN_MINUTES)) && $at->lt($end);
            });
    }

    /** Today's attendance for the Helper card: the open record, or the duty they can time in for. */
    public function today(Helper $helper): array
    {
        $open = HelperAttendance::with('schedule')->where('helper_id', $helper->id)->whereNotNull('time_in')->whereNull('time_out')->where('absent', false)->latest('id')->first();
        $duty = $open?->schedule ?? $this->dutyForTimeIn($helper);
        $record = $open ?? ($duty ? HelperAttendance::where('helper_schedule_id', $duty->id)->first() : null);

        return ['duty' => $duty, 'record' => $record, 'recent' => HelperAttendance::with('schedule', 'verifier')->where('helper_id', $helper->id)->latest('id')->limit(5)->get()];
    }

    public function timeIn(Helper $helper): HelperAttendance
    {
        try {
            return DB::transaction(function () use ($helper) {
                Helper::whereKey($helper->id)->lockForUpdate()->first();
                $duty = $this->dutyForTimeIn($helper);
                if (! $duty) {
                    throw ValidationException::withMessages(['attendance' => 'You have no duty to time in for now. You can time in from '.HelperAttendance::EARLY_TIME_IN_MINUTES.' minutes before your duty starts.']);
                }
                if ($existing = HelperAttendance::where('helper_schedule_id', $duty->id)->first()) {
                    throw ValidationException::withMessages(['attendance' => $this->alreadyMessage($existing)]);
                }
                [$start] = HelperAttendance::shiftWindow($duty);
                $late = now()->gt($start) ? (int) floor($start->diffInSeconds(now()) / 60) : 0;
                $record = HelperAttendance::create(['helper_id' => $helper->id, 'helper_schedule_id' => $duty->id, 'time_in' => now(), 'minutes_late' => min($late, 65535)]);
                SupportAudit::record('helper_timed_in', $record, ['helper_schedule_id' => $duty->id, 'minutes_late' => $record->minutes_late]);

                return $record;
            }, 3);
        } catch (QueryException $e) {
            // Two time-ins at once: the unique duty key keeps the first.
            $duty = $this->dutyForTimeIn($helper);
            $existing = $duty ? HelperAttendance::where('helper_schedule_id', $duty->id)->first() : null;
            throw ValidationException::withMessages(['attendance' => $existing ? $this->alreadyMessage($existing) : 'Your time in could not be saved. Try again.']);
        }
    }

    public function timeOut(Helper $helper): HelperAttendance
    {
        return DB::transaction(function () use ($helper) {
            Helper::whereKey($helper->id)->lockForUpdate()->first();
            $record = HelperAttendance::with('schedule')->where('helper_id', $helper->id)->whereNotNull('time_in')->whereNull('time_out')->where('absent', false)->lockForUpdate()->latest('id')->first();
            if (! $record) {
                throw ValidationException::withMessages(['attendance' => 'You are not timed in. Time in first.']);
            }
            if (Session::where('helper_id', $helper->id)->where('session_status', Session::STATUS_ACTIVE)->exists()) {
                throw ValidationException::withMessages(['attendance' => 'Finish your live session before you time out.']);
            }
            [, $end] = HelperAttendance::shiftWindow($record->schedule);
            $record->update(['time_out' => now(), 'left_early' => now()->lt($end)]);
            SupportAudit::record('helper_timed_out', $record, ['left_early' => $record->left_early]);
            // Timing out ends the Helper's availability for this duty.
            $fresh = Helper::find($helper->id);
            if ($fresh && $fresh->availability === 'available') {
                $fresh->setAvailability('unavailable', 'Timed out');
            }

            return $record;
        }, 3);
    }

    /** Every few minutes: time out open duties at the shift end, and mark ended duties with no time in as Absent. */
    public function sweep(): array
    {
        $timedOut = 0;
        $absent = 0;
        HelperAttendance::with('schedule')->whereNotNull('time_in')->whereNull('time_out')->where('absent', false)->get()
            ->each(function (HelperAttendance $record) use (&$timedOut) {
                if (! $record->schedule) {
                    return;
                }
                [, $end] = HelperAttendance::shiftWindow($record->schedule);
                if ($end->isFuture()) {
                    return;
                }
                // Conditional update: a manual time out at the same moment wins.
                $timedOut += HelperAttendance::whereKey($record->id)->whereNull('time_out')
                    ->update(['time_out' => $end->copy()->utc(), 'auto_timed_out' => true, 'updated_at' => now()]);
            });
        $from = now('Asia/Manila')->subDays(2)->toDateString();
        HelperSchedule::where('is_active', true)->whereNull('archived_at')->whereDate('date', '>=', $from)->whereDate('date', '<=', now('Asia/Manila')->toDateString())
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('helper_attendance')->whereColumn('helper_attendance.helper_schedule_id', 'helper_schedules.id'))
            ->get()->each(function (HelperSchedule $duty) use (&$absent) {
                [, $end] = HelperAttendance::shiftWindow($duty);
                if ($end->isFuture()) {
                    return;
                }
                $absent += DB::table('helper_attendance')->insertOrIgnore(['helper_id' => $duty->helper_id, 'helper_schedule_id' => $duty->id, 'absent' => true,
                    'minutes_late' => 0, 'left_early' => false, 'auto_timed_out' => false, 'created_at' => now(), 'updated_at' => now()]);
            });

        return ['timed_out' => $timedOut, 'absent' => $absent];
    }

    /** A Moderator verifies a finished duty. The first verification stands. A changed number of minutes needs a note. */
    public function verify(HelperAttendance $record, User $moderator, ?int $minutes, ?string $note): HelperAttendance
    {
        abort_unless($moderator->role === 'moderator' && $moderator->is_active, 403);

        return DB::transaction(function () use ($record, $moderator, $minutes, $note) {
            $record = HelperAttendance::with('schedule', 'verifier.moderator')->lockForUpdate()->findOrFail($record->id);
            if ($record->verified_at) {
                throw ValidationException::withMessages(['verify' => ($record->verifier?->moderator?->full_name ?? 'Another Moderator').' already verified this duty.']);
            }
            if (! $record->isClosed()) {
                throw ValidationException::withMessages(['verify' => 'The Helper is still on this duty. Verify it after they time out.']);
            }
            $worked = $record->workedMinutes();
            $minutes ??= $worked;
            $note = trim((string) $note);
            if ($minutes !== $worked && mb_strlen($note) < 5) {
                throw ValidationException::withMessages(['verification_note' => 'Say why the verified time differs from the recorded '.HelperAttendance::hoursLabel($worked).'.']);
            }
            [$start, $end] = HelperAttendance::shiftWindow($record->schedule);
            $max = (int) floor($start->diffInSeconds($end) / 60);
            if ($minutes < 0 || $minutes > $max) {
                throw ValidationException::withMessages(['verified_minutes' => 'Verified time must be between 0 and the duty length ('.HelperAttendance::hoursLabel($max).').']);
            }
            $record->update(['verified_by' => $moderator->id, 'verified_at' => now(), 'verified_minutes' => $minutes, 'verification_note' => $note !== '' ? $note : null]);
            SupportAudit::record('helper_attendance_verified', $record, ['verified_minutes' => $minutes, 'recorded_minutes' => $worked]);

            return $record;
        }, 3);
    }

    /** Attendance records whose duty falls in the dates, newest first. */
    public function query(Collection $helperIds, string $from, string $to)
    {
        return HelperAttendance::with('helper', 'schedule', 'verifier.moderator')->whereIn('helper_id', $helperIds)
            ->whereHas('schedule', fn ($q) => $q->whereDate('date', '>=', $from)->whereDate('date', '<=', $to))
            ->orderByDesc(HelperSchedule::select('date')->whereColumn('helper_schedules.id', 'helper_attendance.helper_schedule_id'))->orderByDesc('id');
    }

    /** Per Helper: verified hours, late and absent counts, and duties waiting for verification. */
    public function totals(Collection $helperIds, string $from, string $to): Collection
    {
        return $this->query($helperIds, $from, $to)->get()->groupBy('helper_id')->map(fn (Collection $rows) => [
            'verified_hours' => round($rows->whereNotNull('verified_at')->sum('verified_minutes') / 60, 2),
            'late' => $rows->filter->isLate()->count(),
            'absent' => $rows->where('absent', true)->count(),
            'left_early' => $rows->where('left_early', true)->count(),
            'unverified' => $rows->whereNull('verified_at')->filter->isClosed()->count(),
        ]);
    }

    private function alreadyMessage(HelperAttendance $record): string
    {
        if ($record->absent) {
            return 'This duty is already marked Absent. Ask your Moderator if this is wrong.';
        }

        return 'You already timed in at '.$record->time_in->copy()->timezone('Asia/Manila')->format('g:i A').' PHT'.($record->time_out ? ' and timed out at '.$record->time_out->copy()->timezone('Asia/Manila')->format('g:i A').' PHT.' : '.');
    }
}
