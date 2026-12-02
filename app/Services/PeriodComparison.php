<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Period-based analytics from the COMPASS paper (Performance Analytics Computation):
 *  - Percentage change = ((current - previous) / previous) x 100, compared with the immediately
 *    preceding period of the same length; "Not Applicable" when the previous value is zero or missing.
 *  - Three-month rolling average = (this month + previous month + two months earlier) / 3.
 *  - Cumulative average: computed directly from all records up to the end of the selected period
 *    (never an average of averages).
 * Values are rounded to two decimal places.
 */
class PeriodComparison
{
    public const NOT_APPLICABLE = 'Not Applicable';

    /** The period of the same length that ends where the given one starts. */
    public static function previous(AnalyticsPeriod $period): AnalyticsPeriod
    {
        $seconds = $period->start->diffInSeconds($period->end);

        return new AnalyticsPeriod($period->start->subSeconds((int) $seconds), $period->start);
    }

    /** From the first recorded activity up to the end of the given period. */
    public static function cumulative(AnalyticsPeriod $period, ?CarbonImmutable $firstRecord): AnalyticsPeriod
    {
        $start = $firstRecord ? $firstRecord->timezone(AnalyticsPeriod::TIMEZONE)->startOfDay() : $period->start;

        return new AnalyticsPeriod($start->min($period->start), $period->end);
    }

    /** Percentage change, or null ("Not Applicable") when either value is missing or the previous one is zero. */
    public static function change(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null || abs($previous) < 1e-9) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 2);
    }

    /** "+12.50%", "-3.00%", "0.00%" or "Not Applicable". */
    public static function format(?float $change): string
    {
        if ($change === null) {
            return self::NOT_APPLICABLE;
        }

        return ($change > 0 ? '+' : '').number_format($change, 2).'%';
    }

    /** "up", "down", "flat" or "na" for styling. */
    public static function direction(?float $change): string
    {
        return $change === null ? 'na' : ($change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat'));
    }

    /**
     * Rolling average over the last $window values (default three months). Positions without
     * enough earlier values, or with a missing value in the window, are null.
     *
     * @param  array<int, float|int|null>  $values
     * @return array<int, float|null>
     */
    public static function rolling(array $values, int $window = 3): array
    {
        $values = array_values($values);
        $out = [];
        foreach ($values as $i => $value) {
            $slice = $i + 1 >= $window ? array_slice($values, $i - $window + 1, $window) : [];
            $out[] = $slice && ! in_array(null, $slice, true) ? round(array_sum($slice) / $window, 2) : null;
        }

        return $out;
    }
}
