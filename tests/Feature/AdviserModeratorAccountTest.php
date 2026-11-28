<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\StaffMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA: Advisers add Moderators. */
class AdviserModeratorAccountTest extends TestCase
{
    use RefreshDatabase;

    private function adviser(): User
    {
        $user = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => $user->email]);

        return $user;
    }

    public function test_adviser_sees_the_add_moderator_button_and_form(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->get(route('adviser.helpers'))->assertOk()->assertSee(route('adviser.moderators.create'), false)->assertSee('Add a Moderator');
        $this->get(route('adviser.moderators.create'))->assertOk()->assertSee('Create Moderator account');
    }

    public function test_adviser_creates_an_active_moderator_who_gets_a_set_password_email(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.moderators.store'), ['first_name' => 'Karla', 'last_name' => 'Uy', 'email' => 'Karla.Uy@Gmail.com'])
            ->assertRedirect(route('adviser.helpers'))->assertSessionHas('success');

        $user = User::where('email', 'karla.uy@gmail.com')->firstOrFail();
        $this->assertSame('moderator', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->approval_status);
        $this->assertSame('Karla Uy', $user->name);
        $this->assertTrue(Moderator::where('user_account_id', $user->id)->where('first_name', 'Karla')->exists());
        $mail = StaffMail::where('event_key', 'account-created-'.$user->id)->firstOrFail();
        $this->assertStringContainsString('Set your password here', $mail->payload['message']);
        $this->assertStringContainsString('Maria Santos', $mail->payload['message']);
        $this->assertTrue(Notification::where('user_account_id', $user->id)->where('title', 'Welcome to COMPASS')->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderator_account_created_by_adviser', 'user_account_id' => $adviser->id]);
    }

    public function test_duplicate_or_invalid_details_are_refused(): void
    {
        $adviser = $this->adviser();
        User::factory()->create(['email' => 'taken@gmail.com']);
        $this->actingAs($adviser)->post(route('adviser.moderators.store'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'TAKEN@gmail.com'])->assertSessionHasErrors('email');
        $this->post(route('adviser.moderators.store'), ['first_name' => '', 'last_name' => 'B', 'email' => 'not-an-email'])->assertSessionHasErrors(['first_name', 'email']);
        $this->assertDatabaseCount('moderators', 0);
    }

    public function test_only_an_active_adviser_can_add_moderators(): void
    {
        foreach (['seeker', 'helper', 'moderator', 'professional', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->post(route('adviser.moderators.store'), ['first_name' => 'X', 'last_name' => 'Y', 'email' => $role.'.made@gmail.com'])->assertForbidden();
        }
        $inactive = $this->adviser();
        $inactive->update(['is_active' => false]);
        $this->actingAs($inactive)->post(route('adviser.moderators.store'), ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'inactive.made@gmail.com'])->assertForbidden();
        $this->assertDatabaseCount('moderators', 0);
    }
}
