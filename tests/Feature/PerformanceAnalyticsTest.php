<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Session;
use App\Models\User;
use App\Services\PerformanceAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** COMPASS paper 4.4: the Performance Analytics page for Advisers, Moderators and Administrators. */
class PerformanceAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function adviser(string $name): array
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $user->id, 'first_name' => $name, 'last_name' => 'Adviser', 'email' => $user->email]);
        $account = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $account->id, 'adviser_id' => $adviser->id, 'first_name' => $name.'s', 'last_name' => 'Helper', 'email' => $account->email]);

        return [$user, $helper];
    }

    private function completedSession(Helper $helper, int $daysAgo): Session
    {
        $seeker = HelpSeeker::create(['user_account_id' => ($account = User::factory()->create(['role' => 'seeker']))->id, 'generated_alias' => 'Seeker'.$account->id]);

        return Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_type' => 'chat', 'session_status' => 'completed',
            'risk_level' => 'low', 'created_date' => now()->subDays($daysAgo)->subHour(),
            'start_time' => now()->subDays($daysAgo)->subMinutes(50), 'end_time' => now()->subDays($daysAgo)->subMinutes(10)]);
    }

    public function test_only_advisers_moderators_and_administrators_can_open_it(): void
    {
        $this->get(route('performance.analytics'))->assertRedirect();
        foreach (['moderator', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]))->get(route('performance.analytics'))->assertOk();
        }
        foreach (['seeker', 'helper', 'professional'] as $role) {
            $response = $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]))->get(route('performance.analytics'));
            $this->assertNotSame(200, $response->getStatusCode(), $role);
        }
    }

    public function test_adviser_sees_every_indicator_with_its_formula_for_their_own_helpers_only(): void
    {
        [$ada, $adasHelper] = $this->adviser('Ada');
        [, $benHelper] = $this->adviser('Ben');
        $this->completedSession($adasHelper, 2);
        $this->completedSession($adasHelper, 40);
        $this->completedSession($benHelper, 2);

        $page = $this->actingAs($ada)->get(route('performance.analytics'))->assertOk()
            ->assertSee('href="'.route('performance.analytics').'"', false)->assertDontSee($benHelper->full_name)
            ->assertViewHas('indicators', fn ($i) => collect($i)->get('completed')['value'] === '1' && collect($i)->get('completed')['previous'] === '1');
        foreach (PerformanceAnalytics::INDICATORS as [$label, , , $formula]) {
            $page->assertSee($label)->assertSee($formula);
        }
        $this->get(route('performance.analytics', ['helper_id' => $benHelper->id]))->assertForbidden();
        $this->get(route('performance.analytics', ['helper_id' => $adasHelper->id]))->assertOk();
    }

    public function test_page_is_organised_for_reading_with_formulas_in_a_panel_and_plain_comparisons(): void
    {
        [$ada, $helper] = $this->adviser('Ada');
        $this->completedSession($helper, 2);

        $page = $this->actingAs($ada)->get(route('performance.analytics'))->assertOk()
            // The formulas table opens from a button instead of filling the end of the page.
            ->assertSee('data-dialog-open="paMeasures"', false)->assertSee('<dialog id="paMeasures"', false)
            ->assertDontSee('href="#measures"', false)
            // Section links mark where the reader is.
            ->assertSee('data-pa-jump', false)
            // KPI comparisons are plain sentences, never "Not Applicable was 0".
            ->assertViewHas('indicators', fn ($i) => $i['completed']['compare'] === 'None in the previous period'
                && $i['cancelled']['compare'] === 'None in either period'
                && $i['average_duty_hours']['compare'] === 'No records in this period');
        $this->assertStringNotContainsString('Not Applicable', $page->getContent());
    }

    public function test_an_empty_period_shows_one_message_instead_of_an_empty_box_for_every_chart(): void
    {
        [$ada] = $this->adviser('Ada');
        $content = $this->actingAs($ada)->get(route('performance.analytics', ['period' => 'weekly']))->assertOk()
            ->assertSee('No sessions were recorded for these filters.')->getContent();
        $this->assertLessThanOrEqual(1, substr_count($content, 'No data for this period'));
    }

    public function test_it_shows_the_latest_available_records_when_the_last_30_days_are_empty(): void
    {
        [$ada, $helper] = $this->adviser('Ada');
        $this->actingAs($ada)->get(route('performance.analytics'))->assertOk()->assertViewHas('fallback', false);

        $this->completedSession($helper, 90);
        $this->get(route('performance.analytics'))->assertOk()->assertSee('latest available records')
            ->assertViewHas('fallback', true)->assertViewHas('indicators', fn ($i) => collect($i)->get('completed')['value'] === '1');
        // A period picked on purpose is shown as it is.
        $this->get(route('performance.analytics', ['period' => 'weekly']))->assertOk()->assertViewHas('fallback', false);
    }

    public function test_page_content_follows_the_collapsed_sidebar_when_the_sidebar_comes_after_it(): void
    {
        $this->assertStringContainsString('body:has(> .sidebar.collapsed) .main-content', file_get_contents(public_path('css/compass-ui.css')));
    }
}
