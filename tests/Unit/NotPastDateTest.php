<?php

namespace Tests\Unit;

use App\Rules\NotPastDate;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class NotPastDateTest extends TestCase
{
    private function passes(?string $value, ?string $current = null): bool
    {
        return Validator::make(['date' => $value], ['date' => ['nullable', new NotPastDate($current)]])->passes();
    }

    public function test_scheduling_dates_must_be_today_or_later_in_philippine_time(): void
    {
        // 18:00 UTC on Dec 14 is already Dec 15 in Manila.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 18:00:00', 'UTC'));
        $this->assertSame('2026-12-15', NotPastDate::today());
        $this->assertTrue($this->passes('2026-12-15'));
        $this->assertTrue($this->passes('2027-01-02'));
        $this->assertFalse($this->passes('2026-12-14'));
        $this->assertTrue($this->passes(null));

        // A record that already holds a past date can be saved without changing it, but not moved to another past date.
        $this->assertTrue($this->passes('2026-11-30', '2026-11-30 00:00:00'));
        $this->assertFalse($this->passes('2026-11-29', '2026-11-30'));
        $this->assertSame('2026-11-30', NotPastDate::min('2026-11-30'));
        $this->assertSame('2026-12-15', NotPastDate::min('2027-03-01'));
        $this->assertSame('2026-12-15', NotPastDate::min(null));
    }
}
