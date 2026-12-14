<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Announcement;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** COMPASS paper, Notification System: program announcements to chosen groups. */
class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function adviserWithHelper(): array
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $user->email]);
        $hu = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $adviser->id, 'first_name' => 'Hal', 'last_name' => 'Helper', 'email' => $hu->email]);

        return [$user, $hu];
    }

    public function test_admin_sends_to_chosen_roles_and_recipients_can_read_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $seeker = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'Seeker'.$seeker->id]);
        $inactive = User::factory()->create(['role' => 'seeker', 'is_active' => false]);
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.announcements'))->assertOk()
            ->assertSee('New announcement')->assertSee('value="seeker"', false)->assertSee('value="admin"', false);
        $this->post(route('admin.announcements.store'), ['title' => 'Duty change', 'message' => "Hotline hours change on Friday.\nStay safe.", 'audience' => ['seeker']])
            ->assertRedirect(route('admin.announcements'))->assertSessionHas('success', 'Announcement sent to 1 person.');

        $announcement = Announcement::firstOrFail();
        $this->assertSame(1, $announcement->recipient_count);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $seeker->id, 'title' => 'Announcement: Duty change', 'notification_type' => 'announcement', 'link' => '/announcements/'.$announcement->id]);
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $inactive->id, 'notification_type' => 'announcement']);
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $moderator->id, 'notification_type' => 'announcement']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement_posted']);

        $this->actingAs($seeker)->get(route('announcements.show', $announcement))->assertOk()
            ->assertSee('Duty change')->assertSee('Hotline hours change on Friday.')->assertSee('the COMPASS Administrator');
        $this->actingAs($moderator)->get(route('announcements.show', $announcement))->assertNotFound();
    }

    public function test_validation_and_empty_audience(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.announcements.store'), ['title' => '', 'message' => '', 'audience' => []])
            ->assertSessionHasErrors(['title', 'message', 'audience']);
        $this->post(route('admin.announcements.store'), ['title' => 'Hi', 'message' => 'Hello', 'audience' => ['everyone']])->assertSessionHasErrors('audience.0');
        $this->post(route('admin.announcements.store'), ['title' => 'Hi', 'message' => 'Hello', 'audience' => ['professional']])
            ->assertSessionHasErrors(['audience' => 'Nobody active is in the chosen group yet.']);
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_adviser_can_write_to_own_helpers_and_moderators_only(): void
    {
        [$adviserUser, $helperUser] = $this->adviserWithHelper();
        [, $otherHelper] = $this->adviserWithHelper();
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        $this->actingAs($adviserUser)->get(route('adviser.announcements', ['tab' => 'write']))->assertOk()
            ->assertSee('value="my_helpers"', false)->assertSee('value="moderators"', false)->assertDontSee('value="seeker"', false);
        $this->post(route('adviser.announcements.store'), ['title' => 'Team huddle', 'message' => 'Huddle at 6 PM.', 'audience' => ['seeker']])
            ->assertSessionHasErrors('audience.0');
        $this->post(route('adviser.announcements.store'), ['title' => 'Team huddle', 'message' => 'Huddle at 6 PM.', 'audience' => ['my_helpers', 'moderators']])
            ->assertSessionHas('success', 'Announcement sent to 2 people.');

        $this->assertTrue(Notification::where('user_account_id', $helperUser->id)->where('notification_type', 'announcement')->exists());
        $this->assertTrue(Notification::where('user_account_id', $moderator->id)->where('notification_type', 'announcement')->exists());
        $this->assertFalse(Notification::where('user_account_id', $otherHelper->id)->where('notification_type', 'announcement')->exists());
    }

    public function test_withdraw_removes_the_notifications_and_only_the_author_or_admin_can(): void
    {
        [$adviserUser, $helperUser] = $this->adviserWithHelper();
        [$otherAdviser] = $this->adviserWithHelper();
        $this->actingAs($adviserUser)->post(route('adviser.announcements.store'), ['title' => 'Team huddle', 'message' => 'Huddle.', 'audience' => ['my_helpers']]);
        $announcement = Announcement::firstOrFail();

        $this->actingAs($otherAdviser)->delete(route('adviser.announcements.destroy', $announcement))->assertForbidden();
        $this->actingAs($helperUser)->delete(route('adviser.announcements.destroy', $announcement))->assertForbidden();
        $this->actingAs($adviserUser)->delete(route('adviser.announcements.destroy', $announcement))->assertRedirect(route('adviser.announcements'));
        $this->assertDatabaseCount('announcements', 0);
        $this->assertFalse(Notification::withoutGlobalScopes()->where('popup_event_key', 'announcement:'.$announcement->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement_withdrawn']);
    }

    public function test_other_roles_cannot_manage_announcements(): void
    {
        foreach (['seeker', 'helper', 'moderator', 'professional'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->actingAs($user)->post(route('admin.announcements.store'), ['title' => 'x', 'message' => 'y', 'audience' => ['seeker']])->assertForbidden();
            $this->actingAs($user)->post(route('adviser.announcements.store'), ['title' => 'x', 'message' => 'y', 'audience' => ['moderators']])->assertForbidden();
        }
    }

    public function test_adviser_switches_between_viewing_and_making_announcements(): void
    {
        [$adviserUser] = $this->adviserWithHelper();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'System Administrator']);
        app(\App\Services\AnnouncementService::class)->post($admin, 'Semester break', 'COMPASS pauses over the break.', ['adviser']);
        app(\App\Services\AnnouncementService::class)->post($adviserUser, 'Team huddle', 'Huddle at 6 PM.', ['my_helpers']);

        // View announcements opens first: what the Administrator sent and what the Adviser sent, without the form.
        $this->actingAs($adviserUser)->get(route('adviser.announcements'))->assertOk()
            ->assertSee('View announcements')->assertSee('Make an announcement')->assertSee('aria-current="page"', false)
            ->assertSeeInOrder(['Received', 'Semester break', 'From System Administrator', 'Sent by you', 'Team huddle'])
            ->assertDontSee('name="title"', false);
        // Make an announcement shows only the form.
        $this->get(route('adviser.announcements', ['tab' => 'write']))->assertOk()->assertSee('name="title"', false)->assertDontSee('Semester break');
        // A mistake brings the Adviser back to the form with the message.
        $this->from(route('adviser.announcements', ['tab' => 'write']))->post(route('adviser.announcements.store'), ['title' => '', 'message' => 'x', 'audience' => ['my_helpers']])
            ->assertRedirect(route('adviser.announcements', ['tab' => 'write']));
        $this->get(route('adviser.announcements'))->assertSee('name="title"', false);
        // The Administrator's page is unchanged: form and list side by side.
        $this->actingAs($admin)->get(route('admin.announcements'))->assertOk()->assertSee('name="title"', false)->assertSee('Sent announcements')->assertDontSee('Make an announcement');
    }
}
