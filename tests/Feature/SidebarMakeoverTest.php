<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Sidebar makeover of December 9, 2026: compact rows, a clear active item and a one-row footer. */
class SidebarMakeoverTest extends TestCase
{
    private function css(): string
    {
        return file_get_contents(public_path('css/compass-sidebar.css'));
    }

    public function test_rows_are_compact_so_the_whole_menu_fits_on_a_laptop(): void
    {
        $css = $this->css();
        $this->assertStringContainsString("html.compass-ui:not([data-admin-theme=\"dark\"]) :is(.sidebar, .admin-sidebar) {\n    background: #f4f9f6;", str_replace("\r\n", "\n", $css));
        $this->assertMatchesRegularExpression('/\.compass-ui :is\(\.sidebar, \.admin-sidebar\) \.nav-item \{\s*min-height: 36px;/', $css);
        $this->assertStringContainsString('text-transform: none;', $css);
    }

    public function test_active_item_is_a_white_tab_with_the_green_bar(): void
    {
        $this->assertStringContainsString('box-shadow: inset 3px 0 0 var(--admin-accent, #04a052), 0 0 0 1px #d8e8de', $this->css());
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
