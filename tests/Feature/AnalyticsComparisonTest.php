<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** COMPASS paper: each measure is compared with the previous period and shown as a cumulative value. */
class AnalyticsComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_adviser_performance_table_compares_with_the_previous_period_and_cumulative(): void
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $user->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $adviser->id, 'first_name' => 'Hal', 'last_name' => 'Helper', 'email' => $hu->email]);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'Seeker'.$su->id]);
        $session = fn (int $daysAgo) => Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_type' => 'chat',
            'session_status' => 'completed', 'risk_level' => 'low', 'created_date' => now()->subDays($daysAgo)->subHour(),
            'start_time' => now()->subDays($daysAgo)->subMinutes(50), 'end_time' => now()->subDays($daysAgo)->subMinutes(10)]);
        $session(2);        // this period (last 30 days)
        $session(40);       // previous 30 days
        $session(45);       // previous 30 days
        $session(200);      // only in the cumulative value

        $this->actingAs($user)->get(route('adviser.reports', ['tab' => 'performance', 'period' => 'monthly']))->assertOk()
            ->assertSeeInOrder(['This period', 'Previous period', 'Change', 'Cumulative'])
            ->assertSee('-50.00%')->assertSee('Not Applicable')
            ->assertViewHas('metrics', fn ($m) => $m['completed'] === 1)
            ->assertViewHas('previousMetrics', fn ($m) => $m['completed'] === 2)
            ->assertViewHas('cumulativeMetrics', fn ($m) => $m['completed'] === 4)
            ->assertViewHas('changes', fn ($c) => $c['completed'] === -50.0 && $c['referral_approval_rate'] === null);
    }
}
