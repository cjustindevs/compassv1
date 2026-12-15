<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Moderator extends Model
{
    protected $table = 'moderators';

    /** QA: a new Moderator is not shown as Available until they set their password through the emailed link. */
    public const AWAITING_ACTIVATION = 'awaiting_activation';

    /** A shift is a start and end time. An end before the start is an overnight shift. */
    public static function shiftRules(): array
    {
        return ['shift_start' => 'required|date_format:H:i', 'shift_end' => 'required|date_format:H:i|different:shift_start'];
    }

    public static function shiftMessages(): array
    {
        return ['shift_start.required' => 'Enter when the shift starts.', 'shift_end.required' => 'Enter when the shift ends.',
            'shift_start.date_format' => 'Enter the start time as hours and minutes.', 'shift_end.date_format' => 'Enter the end time as hours and minutes.',
            'shift_end.different' => 'The shift must end at a different time than it starts.'];
    }

    /** The shift in words, for example "6:00 PM to 11:00 PM" (or "10:00 PM to 6:00 AM (overnight)"). */
    public static function shiftLabel(string $start, string $end): string
    {
        $format = fn ($time) => \Illuminate\Support\Carbon::createFromFormat('H:i', substr($time, 0, 5))->format('g:i A');

        return $format($start).' to '.$format($end).(substr($end, 0, 5) < substr($start, 0, 5) ? ' (overnight)' : '');
    }

    /** The saved shift times in H:i for time inputs, or empty strings. */
    public function shiftInput(string $field): string
    {
        return $this->{$field} ? substr((string) $this->{$field}, 0, 5) : '';
    }

    protected $fillable = [
        'user_account_id',
        'first_name',
        'last_name',
        'assigned_shift',
        'shift_start',
        'shift_end',
        'status',
        'email',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id', 'id');
    }

    /** Account state shown to Advisers: Awaiting activation, Active or Deactivated. */
    public function getAccountStateAttribute(): string
    {
        return match (true) {
            ! ($this->user?->is_active) => 'Deactivated',
            $this->status === self::AWAITING_ACTIVATION => 'Awaiting activation',
            default => 'Active',
        };
    }

    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? '')) ?: ($this->email ?? 'Moderator');
    }
}