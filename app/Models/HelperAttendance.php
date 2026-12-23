<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** One Helper duty: time in, time out, remarks and the Moderator's verification. */
class HelperAttendance extends Model
{
    /** Time in more than this many minutes after the duty starts is Late. */
    public const LATE_AFTER_MINUTES = 15;

    /** A Helper can time in from this many minutes before the duty starts. */
    public const EARLY_TIME_IN_MINUTES = 30;

    protected $table = 'helper_attendance';

    protected $fillable = ['helper_id', 'helper_schedule_id', 'time_in', 'time_out', 'minutes_late', 'left_early', 'auto_timed_out', 'absent',
        'verified_by', 'verified_at', 'verified_minutes', 'verification_note'];

    protected $casts = ['time_in' => 'datetime', 'time_out' => 'datetime', 'verified_at' => 'datetime', 'left_early' => 'boolean',
        'auto_timed_out' => 'boolean', 'absent' => 'boolean', 'minutes_late' => 'integer', 'verified_minutes' => 'integer'];

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(HelperSchedule::class, 'helper_schedule_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** The duty's shift in Philippine Time, whatever the duty-hours setting. */
    public static function shiftWindow(HelperSchedule $duty): array
    {
        $day = Carbon::parse($duty->date->format('Y-m-d'), 'Asia/Manila');
        $start = $day->copy()->setTimeFromTimeString(substr((string) ($duty->shift_start ?: HelperSchedule::OPERATING_START), 0, 5));
        $end = $day->copy()->setTimeFromTimeString(substr((string) ($duty->shift_end ?: HelperSchedule::OPERATING_END), 0, 5));
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function isLate(): bool
    {
        return ! $this->absent && $this->minutes_late > self::LATE_AFTER_MINUTES;
    }

    public function isOpen(): bool
    {
        return $this->time_in && ! $this->time_out && ! $this->absent;
    }

    public function isClosed(): bool
    {
        return $this->absent || ($this->time_in && $this->time_out);
    }

    /** Remarks in words: On time, Late (20 min), Absent, Left early, Auto time-out. */
    public function remarks(): array
    {
        if ($this->absent) {
            return ['Absent'];
        }
        if (! $this->time_in) {
            return [];
        }

        return array_values(array_filter([
            $this->isLate() ? 'Late ('.$this->minutes_late.' min)' : 'On time',
            $this->left_early ? 'Left early' : null,
            $this->auto_timed_out ? 'Auto time-out' : null,
        ]));
    }

    /** Minutes worked inside the shift (time in to time out, within the shift hours). */
    public function workedMinutes(): int
    {
        if ($this->absent || ! $this->time_in || ! $this->time_out || ! $this->schedule) {
            return 0;
        }
        [$start, $end] = self::shiftWindow($this->schedule);
        $from = $this->time_in->copy()->max($start);
        $to = $this->time_out->copy()->min($end);

        return $to->gt($from) ? (int) floor($from->diffInSeconds($to) / 60) : 0;
    }

    public static function hoursLabel(?int $minutes): string
    {
        return $minutes === null ? '—' : intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).' min';
    }
}
