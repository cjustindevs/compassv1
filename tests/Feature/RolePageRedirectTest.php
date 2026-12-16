<?php

namespace Tests\Feature;

use App\Models\Moderator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Opening another role's page (for example an Administrator tab left open after someone else signed in) leads home, not to a 403. */
class RolePageRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function moderator(): User
    {
        $user = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        Moderator::create(['user_account_id' => $user->id, 'first_name' => 'Mona', 'last_name' => 'Rivera', 'email' => $user->email]);

        return $user;
    }

    public function test_a_signed_in_person_opening_another_roles_page_is_taken_to_their_dashboard_with_a_notice(): void
    {
        $user = $this->moderator();
        $notice = 'That page is for Administrator accounts. You are signed in as Moderator, so we opened your dashboard instead.';

        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('moderator.dashboard'))->assertSessionHas('info', $notice);
        $this->actingAs($user)->get(route('admin.users'))->assertRedirect(route('moderator.dashboard'));

        $this->actingAs($user)->followingRedirects()->get(route('admin.dashboard'))
            ->assertOk()->assertSee($notice);
    }

    public function test_form_posts_background_checks_and_signed_out_visitors_are_unchanged(): void
    {
        $user = $this->moderator();

        $this->actingAs($user)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($user)->getJson(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();

        auth()->logout();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_the_notice_names_every_role_a_page_allows(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        \App\Models\HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'Calm'.$seeker->id]);

        $this->actingAs($seeker)->get(route('moderator.queue'))->assertRedirect(route('seeker.dashboard'))
            ->assertSessionHas('info', fn ($message) => str_starts_with($message, 'That page is for Moderator')
                && str_contains($message, 'You are signed in as Seeker'));
    }
}
