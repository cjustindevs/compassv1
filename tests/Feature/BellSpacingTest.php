<?php

namespace Tests\Feature;

use Tests\TestCase;

/** QA, December 7, 2026: the notification bell was crowded by nearby buttons. */
class BellSpacingTest extends TestCase
{
    public function test_desktop_bell_row_is_its_own_strip_with_room_below(): void
    {
        $css = file_get_contents(public_path('css/compass-layout.css'));
        $this->assertStringContainsString('padding: 12px 28px 12px; margin: 0 0 8px;', $css);
        $this->assertStringContainsString('background: transparent; border-bottom: 1px solid #e3ebe6;', $css);
        $this->assertStringContainsString('.compass-ui .mobile-appbar + .workspace-content { padding-top: 16px; }', $css);

        $components = file_get_contents(public_path('css/compass-components.css'));
        $this->assertMatchesRegularExpression('/\.ui-bellbar \{[^}]*padding-bottom: 12px; border-bottom: 1px solid #e3ebe6;/', $components);
    }

    public function test_header_bells_keep_a_clear_gap_from_neighbouring_buttons(): void
    {
        $this->assertStringContainsString('justify-content: flex-end; gap: 14px; }', file_get_contents(public_path('css/admin-dashboard.css')));
        $this->assertStringContainsString('.chat-header-actions{display:flex;align-items:center;justify-content:flex-end;gap:16px;', file_get_contents(resource_path('views/session/chat.blade.php')));
        $this->assertStringContainsString('.voice-room-header [data-notification-slot]{flex:none;margin-inline:4px}', file_get_contents(public_path('css/voice-room.css')));
    }
}
