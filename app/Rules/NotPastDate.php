<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;

/**
 * For dates that schedule something ahead: today or later in Philippine Time.
 * A record that already holds a past date can be saved again without changing it.
 */
class NotPastDate implements ValidationRule
{
    public function __construct(private ?string $current = null)
    {
    }

    /** Today's date in Philippine Time, as Y-m-d. */
    public static function today(): string
    {
        return now(config('app.schedule_timezone', 'Asia/Manila'))->toDateString();
    }

    /** The min attribute for a date input: today, or the saved date when it is earlier. */
    public static function min($current = null): string
    {
        $saved = self::normalize($current);

        return $saved !== null && $saved < self::today() ? $saved : self::today();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $date = self::normalize($value);
        if ($date === null || $date >= self::today() || ($this->current !== null && $date === self::normalize($this->current))) {
            return;
        }
        $fail('Choose today or a later date.');
    }

    private static function normalize($value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return Carbon::parse($value, config('app.schedule_timezone', 'Asia/Manila'))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
