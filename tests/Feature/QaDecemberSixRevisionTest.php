<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA comments of December 6, 2026. */
class QaDecemberSixRevisionTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\SeekerWorkflowFixtures;

    private function helperUser(): User
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-16 19:00', 'Asia/Manila')->utc());
        $this->seed(\Database\Seeders\HelperModuleSeeder::class);
        $user = User::where('role', 'helper')->firstOrFail();
        $this->verifiedHelperFixture($user->helper);

        return $user;
    }

    public function test_add_helper_forms_ask_for_an_email_not_a_school_email(): void
    {
        $adviser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $adviser->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $adviser->email]);
        $this->actingAs($adviser)->get(route('adviser.helpers'))->assertOk()
            ->assertSee('for="hcEmail"><span>Email <span class="people-required"', false)->assertDontSee('School email');

        $this->actingAs(User::factory()->create(['role' => 'moderator', 'is_active' => true]))->get(route('moderator.helpers.create'))->assertOk()
            ->assertSee('for="mhEmail">Email<', false)->assertDontSee('School email');
    }

    public function test_adviser_sidebar_lists_helper_schedules_right_after_manage_helpers(): void
    {
        $adviser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $adviser->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $adviser->email]);
        $html = $this->actingAs($adviser)->get(route('adviser.helpers'))->assertOk()->getContent();
        preg_match_all('/<span class="nav-text">([^<]+)<\/span>/', $html, $labels);
        $at = array_search('Manage Helpers', $labels[1], true);
        $this->assertNotFalse($at);
        $this->assertSame('Helper Schedules', $labels[1][$at + 1]);
    }

    public function test_landing_page_shows_the_pdaf_seal_and_compass_wordmark_without_the_compass_icon(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('images/compass/logo-icon.png', false)
            ->assertSee('images/compass/logo-wordmark.png', false)
            ->assertSee('images/pdaf/pdaf-seal-160', false);
    }

    public function test_dashboard_charts_stay_two_per_row_on_wide_screens(): void
    {
        $css = file_get_contents(public_path('css/compass-layout.css'));
        $this->assertStringNotContainsString('minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr)', $css);
        $this->assertStringContainsString('.co-charts{grid-template-columns:repeat(2,minmax(0,1fr))', file_get_contents(public_path('css/dashboard-overview.css')));
    }

    public function test_actions_heading_lines_up_with_its_buttons_and_tooltips_stay_inside_the_table(): void
    {
        $css = file_get_contents(public_path('css/compass-components.css'));
        $this->assertStringContainsString('.compass-ui .ui-table table th.ui-actions, .compass-ui .ui-table table:has(tbody td.ui-actions:last-child) thead th:last-child { text-align: right; }', $css);
        $this->assertStringContainsString('td.ui-actions .ui-icon-btn[data-tooltip]::after { left: auto; right: 0; transform: none; }', $css);
    }

    public function test_needs_your_attention_uses_one_column_per_item(): void
    {
        $html = $this->blade('<x-ui.attention :items="$items" />', ['items' => [
            ['count' => 29, 'label' => 'Evaluations due', 'href' => '#', 'tone' => 'amber'],
            ['count' => 2, 'label' => 'Screening reviews', 'href' => '#', 'tone' => 'blue'],
            ['count' => 1, 'label' => 'Referrals to review', 'href' => '#', 'tone' => 'blue'],
            ['count' => 1, 'label' => 'Emergencies open', 'href' => '#', 'tone' => 'red'],
        ]]);
        $html->assertSee('--attention-columns: 4', false);
    }

    public function test_helper_dashboard_drops_the_availability_card_and_puts_readiness_beside_todays_duty(): void
    {
        $html = $this->actingAs($this->helperUser())->get(route('helper.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('View availability', $html);
        $this->assertStringNotContainsString('data-dashboard-availability', $html);
        $this->assertLessThan(strpos($html, 'Upcoming duties'), strpos($html, 'Review readiness'), 'Readiness sits in the top duty card.');
        $this->assertLessThan(strpos($html, 'Upcoming duties'), strpos($html, 'Today’s duty'));
        $this->assertStringContainsString('data-duty-upcoming', $html);
    }

    public function test_post_session_notes_mark_every_required_field(): void
    {
        $user = $this->helperUser();
        $session = Session::where('helper_id', $user->helper->id)->firstOrFail();
        $html = $this->actingAs($user)->get(route('helper.session.notes', $session->id))->assertOk()->getContent();
        foreach (['Session summary', 'Observations', 'Actions taken', 'Session result'] as $label) {
            $this->assertMatchesRegularExpression('/>'.$label.' <span style="color:var\(--red-600\);">\*<\/span><\/label>/', $html, $label);
        }
        $this->assertStringContainsString('data-follow-up-star', $html);
    }

    public function test_flag_as_emergency_asks_to_describe_the_emergency(): void
    {
        $view = file_get_contents(resource_path('views/partials/helper-session-actions.blade.php'));
        $this->assertStringContainsString('>Describe the emergency</label>', $view);
        $this->assertStringNotContainsString('What is happening?', $view);
    }
}
