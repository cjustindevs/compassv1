<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\AvailabilityHistory;
use App\Services\DataRetention;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** System Health availability: 5-minute checks, uptime per period, gaps shown as no data. */
class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function vault(): void
    {
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::purge('identity_vault');
        parent::tearDown();
    }

    /** One sample per 5-minute slot from $from for $count slots. */
    private function samples(CarbonImmutable $from, int $count, string $status = 'up'): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = ['sampled_at' => $from->addMinutes(5 * $i)->addSeconds(10), 'status' => $status, 'database_ms' => 3,
                'problems' => $status === 'up' ? null : json_encode(['identity_vault'])];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('health_samples')->insert($chunk);
        }
    }

    public function test_a_check_is_saved_with_its_problems(): void
    {
        $this->vault();
        $this->artisan('health:sample')->expectsOutput('Recorded: up')->assertSuccessful();
        $this->assertDatabaseHas('health_samples', ['status' => 'up', 'problems' => null]);

        config(['identity_vault.key' => null]);
        $this->assertSame('degraded', app(AvailabilityHistory::class)->record());
        $this->assertSame(['identity_vault'], json_decode(DB::table('health_samples')->latest('id')->value('problems'), true));
    }

    public function test_gaps_count_as_no_data_never_as_working_time(): void
    {
        $now = CarbonImmutable::parse('2026-12-08 12:00:00');
        // 24 hours = 288 slots: 150 working, 6 partly working, the rest asleep.
        $this->samples($now->subDay(), 150);
        $this->samples($now->subDay()->addMinutes(5 * 150), 6, 'degraded');

        $summary = app(AvailabilityHistory::class)->summary($now);
        [$day, $week, $month] = $summary['windows'];

        $this->assertSame(156, $day['checked']);
        $this->assertSame(96.1, $day['working']);   // 150 of 156 checked slots, rounded down
        $this->assertSame(3.8, $day['partly']);
        $this->assertSame(53.9, $day['coverage']);  // 156 of 289 possible slots
        $this->assertFalse($day['partial']);
        // Checks began a day ago, so the longer periods are measured from then, and say so.
        $this->assertTrue($week['partial']);
        $this->assertSame($day['working'], $month['working']);

        $states = array_count_values(array_column($summary['strip'], 'state'));
        $this->assertCount(48, $summary['strip']);
        $this->assertGreaterThan(0, $states['none']);
        $this->assertGreaterThan(0, $states['degraded']);
        $this->assertSame(['Identity Vault unreachable'], $summary['problems']);
        $this->assertStringContainsString('no data', collect($summary['strip'])->firstWhere('state', 'none')['label']);
    }

    public function test_full_coverage_never_rounds_a_miss_up_to_100(): void
    {
        $now = CarbonImmutable::parse('2026-12-08 12:00:00');
        $this->samples($now->subDay(), 288);
        $this->samples($now->subDay()->addMinutes(5 * 288), 1, 'degraded');

        $day = app(AvailabilityHistory::class)->summary($now)['windows'][0];
        $this->assertSame(99.6, $day['working']);
        $this->assertSame(100.0, $day['coverage']);
    }

    public function test_system_health_shows_availability(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.system-health'))->assertOk()
            ->assertSee('Availability')->assertSee('No checks recorded yet');

        $this->samples(CarbonImmutable::now()->subHours(6), 60);
        $this->get(route('admin.system-health'))->assertOk()
            ->assertSee('Last 24 hours')->assertSee('Last 7 days')->assertSee('Last 30 days')
            ->assertSee('fully working when checked')->assertSee('the time since checks began')
            ->assertSee('Last 24 hours, in 30-minute blocks')
            ->assertSee('No data: asleep, restarting or the database could not be reached')
            ->assertSee('no data', false);
    }

    public function test_old_checks_are_cleaned_by_data_retention(): void
    {
        $this->samples(CarbonImmutable::now()->subDays(40), 3);
        $this->samples(CarbonImmutable::now()->subDays(2), 3);

        $this->assertSame(3, app(DataRetention::class)->due('health_samples'));
        $this->artisan('retention:run', ['rules' => ['health_samples']])->assertSuccessful();

        $this->assertSame(3, DB::table('health_samples')->count());
        $this->assertDatabaseHas('data_retention_status', ['rule' => 'health_samples', 'last_removed' => 3]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'data_retention_automatic']);
    }
}
