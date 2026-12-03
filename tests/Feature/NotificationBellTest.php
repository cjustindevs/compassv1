<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The top-right notification bell: unread count, the role's notifications page, and live refresh. */
class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    private function unread(User $user, int $count): void
    {
        foreach (range(1, $count) as $i) {
            Notification::create(['user_account_id' => $user->id, 'title' => 'Notice '.$i, 'message' => 'Body', 'notification_type' => 'system', 'status' => 'unread']);
        }
        Notification::create(['user_account_id' => $user->id, 'title' => 'Seen', 'message' => 'Body', 'notification_type' => 'system', 'status' => 'read']);
    }

    private function bellMeta(\Illuminate\Testing\TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/<meta name="compass-bell" content="([^"]+)">/', $response->getContent(), $m), 'The bell settings are on the page.');

        return json_decode(html_entity_decode($m[1]), true);
    }

    public function test_seeker_pages_carry_the_bell_with_the_unread_count(): void
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Bell'.$user->id]);
        $this->unread($user, 3);

        $response = $this->actingAs($user)->get(route('seeker.dashboard'))->assertOk()
            ->assertSee('js/notification-bell.js', false)
            ->assertSee('data-notification-slot', false);
        $meta = $this->bellMeta($response);
        $this->assertSame(3, $meta['count']);
        $this->assertSame(route('notifications'), $meta['url']);
        $this->assertSame(route('notifications.unread-count'), $meta['countUrl']);

        $this->getJson(route('notifications.unread-count'))->assertOk()->assertExactJson(['count' => 3]);
    }

    public function test_the_bell_opens_each_role_s_own_notifications_page(): void
    {
        $adviserUser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $adviserUser->email]);
        $this->unread($adviserUser, 1);
        $meta = $this->bellMeta($this->actingAs($adviserUser)->get(route('adviser.dashboard'))->assertOk());
        $this->assertSame(route('adviser.notifications'), $meta['url']);
        $this->assertSame(1, $meta['count']);

        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $meta = $this->bellMeta($this->actingAs($moderator)->get(route('moderator.dashboard'))->assertOk());
        $this->assertSame(route('moderator.notifications'), $meta['url']);
        $this->assertSame(0, $meta['count']);
        $this->getJson(route('notifications.unread-count'))->assertOk()->assertExactJson(['count' => 0]);
    }

    public function test_admin_header_renders_the_bell_with_its_badge(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->unread($admin, 120);

        $this->actingAs($admin)->get(route('admin.users'))->assertOk()
            ->assertSee('data-notification-bell', false)
            ->assertSee('aria-label="Notifications, 120 unread"', false)
            ->assertSee('>99+</span>', false)
            ->assertSee('href="'.route('notifications').'"', false);
    }

    public function test_sign_in_pages_have_no_bell(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('compass-bell', false)->assertDontSee('notification-bell.js', false);
    }
}
