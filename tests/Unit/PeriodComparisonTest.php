<?php

namespace Tests\Unit;

use App\Services\AnalyticsPeriod;
use App\Services\PeriodComparison;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** COMPASS paper, Performance Analytics Computation: percentage change, rolling and cumulative averages. */
class PeriodComparisonTest extends TestCase
{
    public function test_percentage_change_follows_the_paper_formula(): void
    {
        $this->assertSame(25.0, PeriodComparison::change(50, 40));
        $this->assertSame(-12.5, PeriodComparison::change(35, 40));
        $this->assertSame(0.0, PeriodComparison::change(40, 40));
        $this->assertSame(33.33, PeriodComparison::change(4, 3));
        $this->assertSame('+25.00%', PeriodComparison::format(25.0));
        $this->assertSame('-12.50%', PeriodComparison::format(-12.5));
        $this->assertSame('0.00%', PeriodComparison::format(0.0));
    }

    public function test_previous_value_of_zero_or_missing_is_not_applicable(): void
    {
        $this->assertNull(PeriodComparison::change(10, 0));
        $this->assertNull(PeriodComparison::change(10, null));
        $this->assertNull(PeriodComparison::change(null, 5));
        $this->assertSame('Not Applicable', PeriodComparison::format(null));
        $this->assertSame('na', PeriodComparison::direction(null));
        $this->assertSame('up', PeriodComparison::direction(1.0));
        $this->assertSame('down', PeriodComparison::direction(-1.0));
        $this->assertSame('flat', PeriodComparison::direction(0.0));
    }

    public function test_three_month_rolling_average(): void
    {
        $this->assertSame([null, null, 20.0, 30.0, 40.0], PeriodComparison::rolling([10, 20, 30, 40, 50]));
        $this->assertSame([null, null, 2.33], PeriodComparison::rolling([1, 2, 4]));
        $this->assertSame([null, null, null, null], PeriodComparison::rolling([1, null, 3, 4]), 'A gap in the window gives no average.');
        $this->assertSame([], PeriodComparison::rolling([]));
    }

    public function test_previous_period_has_the_same_length_and_ends_where_the_selected_one_starts(): void
    {
        $period = new AnalyticsPeriod(CarbonImmutable::parse('2026-11-01 00:00', 'Asia/Manila'), CarbonImmutable::parse('2026-12-01 00:00', 'Asia/Manila'));
        $previous = PeriodComparison::previous($period);
        $this->assertTrue($previous->end->equalTo($period->start));
        $this->assertSame($period->start->diffInSeconds($period->end), $previous->start->diffInSeconds($previous->end));
        $this->assertSame('2026-10-02', $previous->start->timezone('Asia/Manila')->toDateString());
    }

    public function test_cumulative_period_starts_at_the_first_record_and_ends_with_the_selection(): void
    {
        $period = new AnalyticsPeriod(CarbonImmutable::parse('2026-11-01 00:00', 'Asia/Manila'), CarbonImmutable::parse('2026-12-01 00:00', 'Asia/Manila'));
        $cumulative = PeriodComparison::cumulative($period, CarbonImmutable::parse('2026-03-15 14:00', 'Asia/Manila'));
        $this->assertSame('2026-03-15', $cumulative->start->timezone('Asia/Manila')->toDateString());
        $this->assertTrue($cumulative->end->equalTo($period->end));
        $this->assertTrue(PeriodComparison::cumulative($period, null)->start->equalTo($period->start));
    }
}
