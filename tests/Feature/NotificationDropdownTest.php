<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA Dec 12: Helpers and Seekers preview notifications in a dropdown instead of leaving the chat. */
class NotificationDropdownTest extends TestCase
{
    use RefreshDatabase;

    private function notice(User $user, string $title, string $status = 'unread', ?string $link = '/request/screening'): Notification
    {
        return Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => $title,
            'message' => 'Message for '.$title, 'link' => $link, 'status' => $status]);
    }

    public function test_recent_lists_only_the_users_own_latest_notifications_with_the_unread_count(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        foreach (range(1, 10) as $i) {
            $this->notice($seeker, "Notice {$i}", $i <= 3 ? 'unread' : 'read');
        }
        $this->notice($other, 'Not yours');

        $data = $this->actingAs($seeker)->getJson(route('notifications.recent'))->assertOk()->json();

        $this->assertSame(3, $data['unread']);
        $this->assertCount(8, $data['items']);
        $this->assertNotContains('Not yours', array_column($data['items'], 'title'));
        $this->assertSame('/request/screening', $data['items'][0]['link']);
        $this->assertStringStartsWith('/notifications/', $data['items'][0]['read_url']);
    }

    public function test_recent_requires_sign_in(): void
    {
        $this->getJson(route('notifications.recent'))->assertUnauthorized();
    }

    public function test_bell_opens_a_dropdown_for_every_role(): void
    {
        foreach (['seeker', 'helper', 'adviser', 'moderator', 'professional'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $html = $this->actingAs($user)->get(route('settings'))->getContent();
            if (preg_match('/<meta name="compass-bell" content="([^"]+)"/', $html, $meta)) {
                $this->assertTrue(json_decode(html_entity_decode($meta[1]), true)['dropdown'], $role);
            }
        }
        $assets = file_get_contents(resource_path('views/partials/ui-assets.blade.php'));
        $this->assertStringContainsString("'dropdown' => true,", $assets);

        $js = file_get_contents(public_path('js/notification-bell.js'));
        $this->assertStringContainsString('View all notifications', $js);
        $this->assertStringContainsString("const DRAFT_KEY = 'compass-chat-draft:' + location.pathname;", $js);
        $this->assertStringContainsString('event.preventDefault();', $js);
    }
}
