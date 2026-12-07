<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin revisions: dashboard without duplicate buttons, accurate period labels, KPI cards on Reports, charts without "View exact values". */
class AdminDashboardRevisionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_menu_lists_every_period_the_server_accepts_and_labels_it_correctly(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['quarterly' => 'Last 90 days', 'yearly' => 'Last 12 months', 'weekly' => 'Last 7 days'] as $period => $label) {
            $html = $this->actingAs($admin)->get(route('admin.dashboard', ['period' => $period]))->assertOk()
                ->assertSee('Showing <strong>'.$label.'</strong>', false)->getContent();
            $this->assertMatchesRegularExpression('/<option value="'.$period.'"\s+selected\s*>/', $html);
        }
        $this->get(route('admin.dashboard'))->assertSee('Showing <strong>Last 30 days</strong>', false)
            ->assertSee('<option value="quarterly"', false)->assertSee('<option value="yearly"', false);
    }

    public function test_charts_have_no_exact_values_toggle_but_keep_a_screen_reader_table(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $html = $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 'yearly']))->assertOk()
            ->assertDontSee('View exact values')->assertDontSee('<details class="analytics-chart-data"', false)->getContent();
        $this->assertStringContainsString('class="analytics-chart-data" data-chart-table', $html);
        $this->assertStringContainsString('The values are listed in the table that follows.', $html);
        // Charts in the same row share the standard height; the role list (6 roles) is not shorter.
        preg_match_all('/data-chart-frame style="height:(\d+)px"/', $html, $heights);
        $this->assertNotEmpty($heights[1]);
        $this->assertGreaterThanOrEqual(240, min(array_map('intval', $heights[1])));
        $css = file_get_contents(resource_path('css/dashboard-analytics.css'));
        $this->assertStringContainsString('.analytics-chart-data:not(.is-visible) { position: absolute; width: 1px;', $css);
        $js = file_get_contents(resource_path('js/compass-charts.js'));
        $this->assertStringContainsString("classList.add('is-visible')", $js);
        $this->assertStringContainsString('keyboardTooltips(chart, canvas)', $js);
    }

    public function test_reports_show_period_totals_as_kpi_cards(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.reports', ['from' => '2026-11-09', 'to' => '2026-12-08']))->assertOk()
            ->assertSee('admin-report-period-cards', false)->assertSee('performance-kpi performance-kpi--icon', false)
            ->assertSee('Requests submitted')->assertSee('Sessions completed')
            ->assertSee('Totals for Nov 9 – Dec 8, 2026 (Philippine Time).')->assertDontSee('Period overview');
    }

    public function test_a_critical_system_status_is_marked_as_needing_action(): void
    {
        $card = view('components.performance-cards', ['cards' => [
            ['label' => 'System status', 'value' => 'Critical', 'raw' => null, 'icon' => 'activity', 'detail' => 'Latest System Health check', 'alert' => true],
            ['label' => 'Total users', 'value' => '3', 'raw' => 3.0, 'icon' => 'users', 'detail' => 'All roles'],
        ]])->render();
        $this->assertSame(1, substr_count($card, 'is-attention'));
        $this->assertSame(1, substr_count($card, 'kpi-attention-tag'));
    }
}
