<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\StaffMail;
use App\Models\SystemAdministrator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Old public staff sign-up: turned off, but requests already waiting can still be approved or rejected. */
class StaffSignupTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'StrongPass!2026';

    /** A request sent through the old public sign-up page before it was turned off. */
    private function pendingUser(string $role = 'adviser', string $email = 'staff.person@gmail.com'): User
    {
        $user = User::factory()->create(['role' => $role, 'email' => strtolower($email), 'password' => self::PASSWORD,
            'is_active' => false, 'email_verified_at' => now(), 'approval_status' => 'pending']);
        $model = ['adviser' => Adviser::class, 'professional' => PsychologyProfessional::class, 'admin' => SystemAdministrator::class][$role];
        $model::create(['user_account_id' => $user->id, 'first_name' => 'Staff', 'last_name' => 'Person', 'email' => $user->email]);

        return $user;
    }

    public function test_public_staff_sign_up_is_off_and_the_login_page_no_longer_links_to_it(): void
    {
        $this->get('/staff/register')->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Staff accounts are created by invitation. Ask a COMPASS Administrator to invite you.');
        $this->get(route('login'))->assertOk()->assertSee('Staff accounts are created by invitation.')
            ->assertDontSee('Request a staff account')->assertDontSee('/staff/register', false);
        $this->post('/staff/register', ['role' => 'adviser', 'first_name' => 'No', 'last_name' => 'Form', 'email' => 'noform@gmail.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertRedirect(route('login'));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_pending_request_sees_the_waiting_message_only_with_the_right_password(): void
    {
        $user = $this->pendingUser();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Your account request is waiting for an Administrator to approve it. We will email you once it is approved.']);
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'WrongPass!2026'])->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->assertGuest();
    }

    public function test_admin_sees_the_request_and_approving_lets_the_person_sign_in(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->pendingUser('adviser', 'new.adviser@gmail.com');
        $this->actingAs($admin)->get(route('admin.users'))->assertOk()
            ->assertSee('Account requests')->assertSee('new.adviser@gmail.com')->assertSee('Pending approval')->assertSee('Create user')
            ->assertSee(route('admin.users.approve', $user), false);
        $this->get(route('admin.users', ['status' => 'pending']))->assertOk()->assertSee('new.adviser@gmail.com');

        $this->post(route('admin.users.approve', $user))->assertRedirect()->assertSessionHas('success');
        $user->refresh();
        $this->assertSame('approved', $user->approval_status);
        $this->assertTrue($user->is_active);
        $this->assertSame($admin->id, $user->approved_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_request_approved', 'user_account_id' => $admin->id]);
        $this->assertTrue(StaffMail::where('event_key', 'staff-approved-'.$user->id)->exists());
        $this->assertTrue(Notification::where('user_account_id', $user->id)->where('title', 'Welcome to COMPASS')->exists());

        auth()->logout();
        $this->post('/login', ['email' => 'new.adviser@gmail.com', 'password' => self::PASSWORD])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_approving_an_administrator_tells_the_other_administrators(): void
    {
        $approver = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        // An Administrator request made before the public form stopped offering the role.
        $user = User::factory()->create(['role' => 'admin', 'email' => 'new.admin@gmail.com', 'is_active' => false, 'approval_status' => 'pending']);
        SystemAdministrator::create(['user_account_id' => $user->id, 'first_name' => 'New', 'last_name' => 'Admin', 'email' => $user->email]);
        $this->actingAs($approver)->get(route('admin.users'))->assertSee('Administrator access');
        $this->post(route('admin.users.approve', $user))->assertSessionHas('success');
        $this->assertTrue(Notification::where('user_account_id', $other->id)->where('title', 'New Administrator approved')->exists());
        $this->assertFalse(Notification::where('user_account_id', $approver->id)->where('title', 'New Administrator approved')->exists());
        $this->assertFalse(Notification::where('user_account_id', $user->id)->where('title', 'New Administrator approved')->exists());
    }

    public function test_rejecting_keeps_the_account_out_and_sends_the_reason(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->pendingUser('professional', 'not.staff@gmail.com');
        $this->actingAs($admin)->post(route('admin.users.reject', $user), ['reason' => 'Not on the staff list.'])->assertSessionHas('success');
        $user->refresh();
        $this->assertSame('rejected', $user->approval_status);
        $this->assertFalse($user->is_active);
        $this->assertSame('Not on the staff list.', $user->approval_note);
        $this->assertStringContainsString('Not on the staff list.', StaffMail::where('event_key', 'staff-rejected-'.$user->id)->firstOrFail()->payload['message']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_request_rejected', 'user_account_id' => $admin->id]);

        auth()->logout();
        $this->post('/login', ['email' => 'not.staff@gmail.com', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Your account request was not approved. Contact the COMPASS Administrator if you think this is a mistake.']);
        $this->assertGuest();
    }

    public function test_a_handled_request_cannot_be_decided_again(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->pendingUser();
        $this->actingAs($admin)->post(route('admin.users.reject', $user))->assertSessionHas('success');
        $this->post(route('admin.users.approve', $user))->assertSessionHas('error', 'This request was already handled.');
        $this->assertSame('rejected', $user->fresh()->approval_status);
        $this->assertFalse($user->fresh()->is_active);
        $existing = User::factory()->create(['role' => 'helper']);
        $this->post(route('admin.users.approve', $existing))->assertSessionHas('error');
        $this->assertNull($existing->fresh()->approval_status);
    }

    public function test_reactivate_cannot_skip_approval(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->pendingUser();
        $this->actingAs($admin)->post(route('admin.users.reactivate', $user), ['confirm_reactivation' => '1'])->assertSessionHasErrors('account');
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame('pending', $user->fresh()->approval_status);
    }

    public function test_only_an_active_administrator_can_decide_requests(): void
    {
        $user = $this->pendingUser();
        foreach (['adviser', 'moderator', 'professional', 'helper', 'seeker'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->post(route('admin.users.approve', $user))->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => false]))->post(route('admin.users.approve', $user))->assertForbidden();
        $this->assertSame('pending', $user->fresh()->approval_status);
    }

    public function test_pending_staff_are_not_offered_in_team_lists(): void
    {
        $user = $this->pendingUser('adviser', 'pending.adviser@gmail.com');
        $user->forceFill(['name' => 'Pendingname Adviser'])->save();
        Adviser::where('user_account_id', $user->id)->update(['first_name' => 'Pendingname']);
        $active = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $active->id, 'first_name' => 'Activename', 'last_name' => 'Adviser', 'email' => $active->email]);
        $this->actingAs(User::factory()->create(['role' => 'moderator']))->get(route('moderator.manage'))->assertOk()
            ->assertSee('Activename')->assertDontSee('Pendingname');
    }
}
