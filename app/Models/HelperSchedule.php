<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class HelperSchedule extends Model
{
    protected $fillable = [
        'helper_id',
        'series_id', 'duty_notes',
        'date',
        'shift_start',
        'shift_end',
        'is_recurring',
        'recurrence_pattern',
        'is_active',
        'is_exception',
        'exception_reason',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
        'date' => 'date',
        'is_recurring' => 'boolean',
        'recurrence_pattern' => 'array',
        'is_active' => 'boolean',
        'is_exception' => 'boolean',
        'approved_at' => 'datetime',
    ];

    /**
     * Default duty hours (6:00 PM to 11:00 PM). Moderators and Advisers can set other
     * same-day hours per duty; these defaults fill the form and cover legacy rows
     * saved without times.
     */
    public const OPERATING_START = '18:00';

    public const OPERATING_END = '23:00';

    /** No new session is assigned in the last minutes of a timed shift, so it can end on time. */
    public const LAST_CALL_MINUTES = 30;

    public function scopeForDate($query, $date)
    {
        return $query->whereDate('date', Carbon::parse($date)->toDateString());
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class, 'helper_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Adviser::class, 'approved_by', 'id');
    }

    /**
     * Testing and legacy all-day rows cover the date. When time enforcement
     * is enabled, timed duties cover their configured shift.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function window(): array
    {
        $tz = config('app.schedule_timezone', 'Asia/Manila');

        // Anchor on the calendar date as stored rather than converting the
        // cast value, which is midnight UTC and would land on the previous day
        // in any timezone behind UTC.
        $day = Carbon::parse(
            $this->date instanceof \DateTimeInterface
                ? $this->date->format('Y-m-d').' 00:00:00'
                : $this->date,
            $tz
        );

        if(!config('app.enforce_duty_hours',false) || (!$this->shift_start && !$this->shift_end))return [$day,$day->copy()->addDay()];
        $start=$day->copy()->setTimeFromTimeString($this->shift_start ?: self::OPERATING_START);
        $end=$day->copy()->setTimeFromTimeString($this->shift_end ?: self::OPERATING_END);
        return [$start,$end];
    }

    /**
     * Whether the duty day covers a given moment.
     */
    public function covers(Carbon $moment): bool
    {
        if (! $this->is_active) {
            return false;
        }

        [$start, $end] = $this->window();

        return $start->lessThanOrEqualTo($moment) && $moment->lessThan($end);
    }

    /**
     * Whether a new session may start at this moment: the shift covers it and, for a
     * timed shift with duty hours enforced, it is not in the last 30 minutes.
     */
    public function acceptsNewSessionsAt(Carbon $moment): bool
    {
        if (! $this->covers($moment)) {
            return false;
        }
        if (! config('app.enforce_duty_hours', false) || (! $this->shift_start && ! $this->shift_end)) {
            return true;
        }
        [, $end] = $this->window();

        return $moment->lessThan($end->copy()->subMinutes(\App\Support\ProgramRules::lastCallMinutes()));
    }

    public function acceptsNewSessions(): bool
    {
        return $this->acceptsNewSessionsAt(now(config('app.schedule_timezone', 'Asia/Manila')));
    }

    /**
     * Whether the duty covers the current moment (its shift hours, or the whole
     * day when duty hours are not enforced).
     */
    public function isWithinShift(): bool
    {
        return $this->covers(now(config('app.schedule_timezone', 'Asia/Manila')));
    }

    /**
     * The active duty day covering a moment, if any.
     */
    public static function coveringShiftFor(int $helperId, ?Carbon $at = null): ?self
    {
        $tz = config('app.schedule_timezone', 'Asia/Manila');
        $moment = ($at ? $at->copy()->setTimezone($tz) : now($tz));

        return static::where('helper_id', $helperId)
            ->where('is_active', true)
            ->whereDate('date', $moment->toDateString())
            ->orderBy('id')
            ->get()
            ->first(fn (self $shift) => $shift->covers($moment));
    }

    public function getShiftDuration(): float
    {
        $minutes = (int) round(
            Carbon::parse($this->shift_start ?: self::OPERATING_START, 'UTC')->diffInMinutes(
                Carbon::parse($this->shift_end ?: self::OPERATING_END, 'UTC'),
                false
            )
        );

        return round($minutes / 60, 2);
    }

    public function isOnDuty(): bool
    {
        return $this->is_active && $this->isWithinShift();
    }

    public function getCapacityUsedAttribute(): int
    {
        return $this->helper?->assignedSessionsCountForShift($this) ?? 0;
    }

    public function getDutyStatusAttribute(): string
    {
        if ($this->archived_at) return 'Past duty (Archived)';
        [, $end] = $this->window();
        if ($end->lte(now())) return 'Past duty';
        if (!$this->isOnDuty()) return 'Scheduled';
        return $this->capacity_used >= \App\Support\ProgramRules::sessionsPerDuty() ? 'At Capacity' : 'On duty';
    }

    public function getShiftLabelAttribute(): string
    {
        if(!$this->shift_start && !$this->shift_end)return 'All day';
        return Carbon::parse($this->shift_start ?: self::OPERATING_START)->format('g:i A').' – '.Carbon::parse($this->shift_end ?: self::OPERATING_END)->format('g:i A');
    }

    public static function readinessDutyFor(int $helperId): ?self
    {
        $now=now(config('app.schedule_timezone','Asia/Manila'));
        return self::where('helper_id',$helperId)->where('is_active',true)->whereDate('date',$now->toDateString())->get()
            ->first(function($shift)use($now){[$start,$end]=$shift->window();return $now->gte($start->copy()->subMinutes(30)) && $now->lt($end);});
    }
}
