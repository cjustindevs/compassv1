<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Compact Admin pages of December 9, 2026: less empty space, Admin pages only. */
class AdminCompactLayoutTest extends TestCase
{
    private function css(): string
    {
        return file_get_contents(public_path('css/admin-dashboard.css'));
    }

    public function test_header_and_page_padding_are_tighter(): void
    {
        $css = $this->css();
        $this->assertStringContainsString('html.compass-ui-admin { --header-height: 58px; }', $css);
        $this->assertStringContainsString('html.compass-ui-admin .admin-app .admin-content { padding: 18px 24px 48px; }', $css);
    }

    public function test_number_cards_put_the_icon_beside_the_label_and_needs_action_never_squeezes_it(): void
    {
        $css = $this->css();
        $this->assertStringContainsString('html.compass-ui-admin .admin-app .performance-kpi.performance-kpi--icon { display: grid; grid-template-columns: auto minmax(0, 1fr);', $css);
        $this->assertStringContainsString('.performance-kpi--icon.is-attention > .kpi-attention-tag { grid-column: 3; grid-row: 1;', $css);
        $this->assertStringContainsString('.performance-kpi--icon.is-attention > .kpi-attention-tag { grid-column: 1 / -1; grid-row: auto; justify-self: start; }', $css);
    }

    public function test_charts_tables_and_settings_rows_are_shorter_on_admin_pages_only(): void
    {
        $css = $this->css();
        $this->assertStringContainsString('.analytics-chart-frame[style="height:240px"] { height: 190px !important; }', $css);
        $this->assertStringContainsString('.admin-content table:not([class*="calendar"]):not([class*="cal-"]) tbody :is(td, th) { padding-top: 8px; padding-bottom: 8px; }', $css);
        $this->assertStringContainsString('html.compass-ui-admin .admin-app .settings-row { min-height: 0; padding: 11px 18px; }', $css);

        // Every compact rule is scoped to the Admin shell, so other roles' dashboards keep their spacing.
        $block = substr($css, strpos($css, '/* ── Compact Admin pages (Dec 9)'));
        preg_match_all('/^([^@\s\/}][^{]*)\{/m', $block, $selectors);
        foreach ($selectors[1] as $selector) {
            $this->assertStringStartsWith('html.compass-ui-admin', trim($selector), $selector);
        }
    }

    public function test_chart_component_still_renders_the_240px_frame_the_override_targets(): void
    {
        $this->assertStringContainsString('default => 240 };', file_get_contents(resource_path('views/components/analytics-chart.blade.php')));
        $this->assertStringContainsString('style="height:{{ $height }}px"', file_get_contents(resource_path('views/components/analytics-chart.blade.php')));
    }
}
