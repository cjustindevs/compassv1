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

    public function test_moderators_have_their_own_page_apart_from_manage_helpers(): void
    {
        $adviser = $this->adviser();
        // QA: Moderators and Helpers are different roles, so they are managed on different pages.
        $this->actingAs($adviser)->get(route('adviser.helpers'))->assertOk()
            ->assertSee('data-dialog-open="addHelperDialog"', false)->assertSee(route('adviser.helpers.store'), false)
            ->assertDontSee('id="addModeratorDialog"', false)->assertSee(route('adviser.moderators'), false);
        $this->get(route('adviser.moderators'))->assertOk()->assertSee('Manage Moderators')
            ->assertSee('data-dialog-open="addModeratorDialog"', false)->assertSee('id="addModeratorDialog"', false)
            ->assertSee('name="shift_start"', false)->assertSee('Create Moderator account')->assertSee(route('adviser.moderators.store'), false);
        // Old links open the dialog on the new page.
        $this->get(route('adviser.moderators.create'))->assertRedirect(route('adviser.moderators', ['add' => 'moderator']));
    }

    public function test_a_new_moderator_is_not_available_until_they_activate_their_account(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.moderators.store'), ['first_name' => 'Nina', 'last_name' => 'Reyes', 'email' => 'nina.reyes@gmail.com', 'shift_start' => '18:00', 'shift_end' => '23:00'])->assertSessionHasNoErrors();
        $moderator = Moderator::where('email', 'nina.reyes@gmail.com')->firstOrFail();
        $this->assertSame(Moderator::AWAITING_ACTIVATION, $moderator->status);
        $this->get(route('adviser.moderators'))->assertOk()->assertSee('Nina Reyes')->assertSee('Has not set a password yet');

        // Setting a password through the emailed link activates the account.
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($moderator->user);
        auth()->logout();
        $this->post(route('password.store'), ['token' => $token, 'email' => 'nina.reyes@gmail.com', 'password' => 'Str0ng!Passw0rd#2026', 'password_confirmation' => 'Str0ng!Passw0rd#2026'])
            ->assertSessionHasNoErrors();
        $this->assertSame('available', $moderator->fresh()->status);
        $this->actingAs($adviser)->get(route('adviser.moderators'))->assertOk()->assertSee('Active')->assertDontSee('Has not set a password yet');
    }

    public function test_the_shift_is_required_as_start_and_end_times(): void
    {
        $html = $this->actingAs($this->adviser())->get(route('adviser.moderators'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input id="mcShiftStart" type="time" name="shift_start" value="" required/', $html);
        $this->assertMatchesRegularExpression('/<input id="mcShiftEnd" type="time" name="shift_end" value="" required/', $html);
        $this->assertStringNotContainsString('name="assigned_shift"', $html);
    }

    public function test_a_mistake_reopens_only_the_dialog_it_came_from_with_the_entries_kept(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->from(route('adviser.moderators'))
            ->post(route('adviser.moderators.store'), ['_form' => 'add-moderator', 'first_name' => 'Karla', 'last_name' => 'Uy', 'email' => 'not-an-email', 'shift_start' => '08:00', 'shift_end' => '12:00'])
            ->assertRedirect(route('adviser.moderators'))->assertSessionHasErrors('email');
        $html = $this->get(route('adviser.moderators'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="addModeratorDialog"[^>]*data-open-on-load/', $html);
        $this->assertStringContainsString('name="shift_start" value="08:00"', $html);
        $this->assertStringContainsString('value="Karla"', $html);
    }

    public function test_the_shift_times_are_saved_and_shown_in_words(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.moderators.store'), ['first_name' => 'Shift', 'last_name' => 'Mod', 'email' => 'shift.mod@gmail.com', 'shift_start' => '18:00', 'shift_end' => '23:00'])->assertSessionHasNoErrors();
        $moderator = Moderator::where('email', 'shift.mod@gmail.com')->firstOrFail();
        $this->assertSame('6:00 PM to 11:00 PM', $moderator->assigned_shift);
        $this->assertSame(['18:00', '23:00'], [$moderator->shiftInput('shift_start'), $moderator->shiftInput('shift_end')]);
        $this->assertSame(Moderator::AWAITING_ACTIVATION, $moderator->fresh()->status);
        $this->assertStringContainsString('Assigned shift: 6:00 PM to 11:00 PM', Notification::where('user_account_id', $moderator->user_account_id)->value('message'));
        $this->get(route('adviser.moderators'))->assertSee('6:00 PM to 11:00 PM');

        $this->post(route('adviser.moderators.store'), ['first_name' => 'Night', 'last_name' => 'Mod', 'email' => 'night.mod@gmail.com', 'shift_start' => '22:00', 'shift_end' => '06:00'])->assertSessionHasNoErrors();
        $this->assertSame('10:00 PM to 6:00 AM (overnight)', Moderator::where('email', 'night.mod@gmail.com')->value('assigned_shift'));

        $this->post(route('adviser.moderators.store'), ['first_name' => 'No', 'last_name' => 'Shift', 'email' => 'no.shift@gmail.com'])
            ->assertSessionHasErrors(['shift_start' => 'Enter when the shift starts.', 'shift_end' => 'Enter when the shift ends.']);
        $this->post(route('adviser.moderators.store'), ['first_name' => 'Same', 'last_name' => 'Time', 'email' => 'same.time@gmail.com', 'shift_start' => '09:00', 'shift_end' => '09:00'])
            ->assertSessionHasErrors(['shift_end' => 'The shift must end at a different time than it starts.']);
        $this->assertFalse(Moderator::whereIn('email', ['no.shift@gmail.com', 'same.time@gmail.com'])->exists());
    }

    public function test_adviser_creates_an_active_moderator_who_gets_a_set_password_email(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser)->post(route('adviser.moderators.store'), ['first_name' => 'Karla', 'last_name' => 'Uy', 'email' => 'Karla.Uy@Gmail.com', 'shift_start' => '18:00', 'shift_end' => '23:00'])
            ->assertRedirect(route('adviser.moderators'))->assertSessionHas('success');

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
        $this->actingAs($adviser)->post(route('adviser.moderators.store'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'TAKEN@gmail.com', 'shift_start' => '18:00', 'shift_end' => '23:00'])->assertSessionHasErrors('email');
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
