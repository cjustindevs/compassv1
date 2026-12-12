<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Sidebar footer of December 9, 2026: the menu keeps its original look; the footer is one row with a log-out icon. */
class SidebarMakeoverTest extends TestCase
{
    private function css(): string
    {
        return file_get_contents(public_path('css/compass-sidebar.css'));
    }

    public function test_menu_keeps_its_original_look(): void
    {
        $css = $this->css();
        // The Dec 9 restyle of the menu (green panel, white active tab, sentence-case groups) was taken back.
        $this->assertStringNotContainsString('background: #f4f9f6;', $css);
        $this->assertStringNotContainsString('text-transform: none;', $css);
        $this->assertStringNotContainsString('0 0 0 1px #d8e8de', $css);
        $this->assertStringContainsString('.compass-ui .sidebar .nav-item { min-height: 36px; padding-top: 7px; padding-bottom: 7px; }', $css);
    }

    public function test_footer_is_one_row_with_a_log_out_icon_and_the_words_kept_for_screen_readers(): void
    {
        $css = $this->css();
        $this->assertStringContainsString('.sidebar-footer > form { grid-column: 2; grid-row: 1; margin: 0; }', $css);
        $this->assertStringContainsString('clip-path: inset(50%)', $css);

        foreach (['partials/sidebar', 'layouts/partials/adviser-sidebar', 'layouts/partials/helper-sidebar', 'layouts/partials/moderator-sidebar', 'layouts/partials/professional-sidebar'] as $view) {
            $this->assertStringContainsString('class="logout-btn" title="Log out"', file_get_contents(resource_path("views/{$view}.blade.php")), $view);
        }
    }

    public function test_admin_log_out_asks_first(): void
    {
        $view = file_get_contents(resource_path('views/components/admin/sidebar.blade.php'));
        $this->assertStringContainsString('data-admin-logout', $view);
        $this->assertStringContainsString("window.confirm('Log out of COMPASS?')", $view);
        $this->assertStringNotContainsString('View Profile &amp; Settings', $view);
    }
}
