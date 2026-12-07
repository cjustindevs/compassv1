<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\StaffInvitation;
use App\Models\SystemAdministrator;
use App\Models\User;
use App\Services\StaffInvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Staff (Adviser, Psychology Professional, Administrator) join COMPASS by an Administrator's invitation. */
class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'StrongPass!2026';

    private function admin(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'admin'] + $attributes);
    }

    /** @return array{0: StaffInvitation, 1: string} invitation and its plain token */
    private function invitation(?User $admin = null, string $role = 'adviser', string $email = 'new.staff@gmail.com', int $hours = 48): array
    {
        $result = app(StaffInvitationService::class)->invite($admin ?? $this->admin(), $email, $role, $hours);

        return [$result['invitation'], basename(parse_url($result['link'], PHP_URL_PATH))];
    }

    private function register(string $token, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('staff.invitation.accept', ['token' => $token]), $overrides + [
            'first_name' => 'Nina', 'last_name' => 'Reyes', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    private function fakeEmail(): void
    {
        config(['otp.delivery_driver' => 'resend', 'services.resend.key' => 'test-only-key',
            'mail.from.address' => 'compass@example.org', 'mail.from.name' => 'COMPASS']);
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'email-123'], 200)]);
    }

    public function test_users_page_has_invite_staff_and_the_two_tabs(): void
    {
        $this->actingAs($this->admin())->get(route('admin.users'))->assertOk()
            ->assertSee('Invite staff')->assertSee('Create user')->assertSee('User directory')->assertSee('Pending invitations')
            ->assertSee('secure, single-use registration link')->assertSee('48 hours (default)')
            ->assertSee(route('admin.invitations.store'), false)
            ->assertDontSee('can also request their own account');
        $this->get(route('admin.users', ['tab' => 'invitations']))->assertOk()->assertSee('No pending invitations')->assertDontSee('class="user-directory-table invitation-table"', false);
    }

    public function test_admin_invites_staff_and_the_email_carries_a_single_use_link(): void
    {
        $this->fakeEmail();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => ' New.Adviser@Gmail.com ', 'role' => 'adviser', 'expires_in' => 48])
            ->assertRedirect(route('admin.users', ['tab' => 'invitations']))->assertSessionHas('success');

        $invitation = StaffInvitation::sole();
        $this->assertSame('new.adviser@gmail.com', $invitation->email);
        $this->assertSame('adviser', $invitation->role);
        $this->assertSame($admin->id, $invitation->invited_by);
        $this->assertNotNull($invitation->sent_at);
        $this->assertNull($invitation->delivery_failure);
        $this->assertEqualsWithDelta(now()->addHours(48)->timestamp, $invitation->expires_at->timestamp, 5);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_sent', 'user_account_id' => $admin->id]);

        $html = null;
        Http::assertSent(function (HttpRequest $request) use (&$html) {
            $html = $request['html'];

            return $request['to'] === ['new.adviser@gmail.com'] && str_contains($request['subject'], 'Adviser');
        });
        $this->assertMatchesRegularExpression('#/invitation/([A-Za-z0-9]{64})#', $html);
        preg_match('#/invitation/([A-Za-z0-9]{64})#', $html, $match);
        // Only a hash of the token is stored.
        $this->assertSame(hash('sha256', $match[1]), $invitation->getRawOriginal('token_hash'));
        $this->assertStringNotContainsString($match[1], json_encode(StaffInvitation::sole()->getAttributes()));

        $this->get(route('admin.users', ['tab' => 'invitations']))->assertOk()->assertSee('new.adviser@gmail.com')->assertSee('Sent ')
            ->assertSee(route('admin.invitations.resend', $invitation), false)->assertSee(route('admin.invitations.revoke', $invitation), false);
    }

    public function test_invitations_are_only_for_the_three_staff_roles_and_set_expiry_choices(): void
    {
        $this->actingAs($this->admin());
        foreach (['seeker', 'helper', 'moderator', 'super-admin'] as $role) {
            $this->post(route('admin.invitations.store'), ['email' => $role.'@gmail.com', 'role' => $role, 'expires_in' => 48])->assertSessionHasErrorsIn('invite', 'role');
        }
        $this->post(route('admin.invitations.store'), ['email' => 'odd@gmail.com', 'role' => 'adviser', 'expires_in' => 5])->assertSessionHasErrorsIn('invite', 'expires_in');
        $this->post(route('admin.invitations.store'), ['email' => 'not-an-email', 'role' => 'adviser', 'expires_in' => 48])->assertSessionHasErrorsIn('invite', 'email');
        $this->assertDatabaseCount('staff_invitations', 0);
        foreach ([24, 72, 168] as $hours) {
            $this->post(route('admin.invitations.store'), ['email' => "h{$hours}@gmail.com", 'role' => 'professional', 'expires_in' => $hours])->assertSessionHasNoErrors();
            $this->assertSame($hours, StaffInvitation::where('email', "h{$hours}@gmail.com")->sole()->valid_hours);
        }
    }

    public function test_an_email_with_an_account_or_a_waiting_invitation_cannot_be_invited_again(): void
    {
        $admin = $this->admin();
        User::factory()->create(['email' => 'taken@gmail.com', 'role' => 'helper']);
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'Taken@gmail.com', 'role' => 'adviser', 'expires_in' => 48])
            ->assertSessionHasErrorsIn('invite', ['email' => 'This email already has a COMPASS account. Find it in the User directory.']);
        $this->post(route('admin.invitations.store'), ['email' => 'once@gmail.com', 'role' => 'adviser', 'expires_in' => 48])->assertSessionHasNoErrors();
        $this->post(route('admin.invitations.store'), ['email' => 'once@gmail.com', 'role' => 'admin', 'expires_in' => 48])->assertSessionHasErrorsIn('invite', 'email');
        $this->assertSame(1, StaffInvitation::where('email', 'once@gmail.com')->count());
    }

    public function test_invited_person_registers_with_the_fixed_email_and_role_and_can_sign_in(): void
    {
        $admin = $this->admin();
        [$invitation, $token] = $this->invitation($admin, 'professional', 'pro.person@gmail.com');

        $this->get(route('staff.invitation.show', ['token' => $token]))->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Complete your registration')->assertSee('pro.person@gmail.com')->assertSee('Psychology Professional')
            ->assertDontSee('name="email"', false)->assertDontSee('name="role"', false);

        // Extra fields cannot change the email or role.
        $this->register($token, ['email' => 'other@gmail.com', 'role' => 'admin'])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your account is ready. Sign in with your email and the password you just set.');

        $user = User::where('email', 'pro.person@gmail.com')->sole();
        $this->assertSame('professional', $user->role);
        $this->assertSame('Nina Reyes', $user->name);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('approved', $user->approval_status);
        $this->assertSame($admin->id, $user->approved_by);
        $this->assertTrue(PsychologyProfessional::where('user_account_id', $user->id)->where('first_name', 'Nina')->exists());
        $this->assertDatabaseMissing('users', ['email' => 'other@gmail.com']);
        $this->assertSame($user->id, $invitation->fresh()->user_id);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_accepted', 'user_account_id' => $user->id]);
        $this->assertTrue(Notification::where('user_account_id', $admin->id)->where('title', 'Invitation accepted')->exists());
        $this->assertGuest();

        $this->post('/login', ['email' => 'pro.person@gmail.com', 'password' => self::PASSWORD])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_each_invited_role_gets_its_staff_profile(): void
    {
        $admin = $this->admin();
        foreach (['adviser' => Adviser::class, 'professional' => PsychologyProfessional::class, 'admin' => SystemAdministrator::class] as $role => $model) {
            [, $token] = $this->invitation($admin, $role, $role.'.invite@gmail.com');
            $this->register($token)->assertRedirect(route('login'));
            $user = User::where('email', $role.'.invite@gmail.com')->sole();
            $this->assertSame($role, $user->role);
            $this->assertTrue($model::where('user_account_id', $user->id)->exists());
        }
    }

    public function test_the_link_works_once(): void
    {
        [, $token] = $this->invitation();
        $this->register($token)->assertRedirect(route('login'));
        $this->get(route('staff.invitation.show', ['token' => $token]))->assertOk()->assertSee('This invitation was already used')->assertDontSee('Create my account');
        $this->register($token, ['first_name' => 'Second'])->assertStatus(410);
        $this->assertSame(1, User::where('email', 'new.staff@gmail.com')->count());
        $this->assertDatabaseMissing('users', ['name' => 'Second Reyes']);
    }

    public function test_expired_revoked_and_unknown_links_do_not_work(): void
    {
        $admin = $this->admin();
        [$expired, $expiredToken] = $this->invitation($admin, 'adviser', 'late@gmail.com', 24);
        $this->travel(25)->hours();
        $this->get(route('staff.invitation.show', ['token' => $expiredToken]))->assertOk()->assertSee('This invitation has expired');
        $this->register($expiredToken)->assertStatus(410);

        [$revoked, $revokedToken] = $this->invitation($admin, 'adviser', 'revoked@gmail.com');
        $this->actingAs($admin)->post(route('admin.invitations.revoke', $revoked))->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_revoked']);
        auth()->logout();
        $this->get(route('staff.invitation.show', ['token' => $revokedToken]))->assertSee('This invitation was cancelled');
        $this->register($revokedToken)->assertStatus(410);

        $this->get(route('staff.invitation.show', ['token' => str_repeat('a', 64)]))->assertOk()->assertSee('This link is not valid');
        $this->get('/invitation/short')->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'late@gmail.com']);
        $this->assertDatabaseMissing('users', ['email' => 'revoked@gmail.com']);
    }

    public function test_resending_replaces_the_link_and_restarts_the_time_limit(): void
    {
        $admin = $this->admin();
        [$invitation, $oldToken] = $this->invitation($admin, 'adviser', 'resend@gmail.com', 24);
        $this->travel(30)->hours();
        $this->fakeEmail();
        $this->actingAs($admin)->get(route('admin.users', ['tab' => 'invitations']))->assertSee('Expired');
        $this->post(route('admin.invitations.resend', $invitation))->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_resent']);
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $invitation->fresh()->expires_at->timestamp, 5);
        $html = null;
        Http::assertSent(function (HttpRequest $request) use (&$html) { $html = $request['html']; return true; });
        preg_match('#/invitation/([A-Za-z0-9]{64})#', $html, $match);
        auth()->logout();

        $this->get(route('staff.invitation.show', ['token' => $oldToken]))->assertSee('This link is not valid');
        $this->register($match[1])->assertRedirect(route('login'));
        $this->assertTrue(User::where('email', 'resend@gmail.com')->exists());
    }

    public function test_links_stop_working_when_the_inviting_administrator_is_deactivated(): void
    {
        $admin = $this->admin();
        [, $token] = $this->invitation($admin);
        $admin->update(['is_active' => false]);
        $this->get(route('staff.invitation.show', ['token' => $token]))->assertSee('This invitation is no longer valid');
        $this->register($token)->assertStatus(410);
        $this->assertDatabaseMissing('users', ['email' => 'new.staff@gmail.com']);
    }

    public function test_registration_needs_a_strong_matching_password_and_names(): void
    {
        [, $token] = $this->invitation();
        $this->register($token, ['password' => 'weak', 'password_confirmation' => 'weak'])->assertSessionHasErrors('password');
        $this->register($token, ['password_confirmation' => 'Different!2026'])->assertSessionHasErrors('password');
        $this->register($token, ['first_name' => ''])->assertSessionHasErrors('first_name');
        $this->assertDatabaseMissing('users', ['email' => 'new.staff@gmail.com']);
    }

    public function test_someone_signed_in_is_asked_to_sign_out_first(): void
    {
        [, $token] = $this->invitation();
        $this->actingAs(User::factory()->create(['role' => 'helper', 'email' => 'helper.person@gmail.com']));
        $this->get(route('staff.invitation.show', ['token' => $token]))->assertOk()->assertSee('Sign out first')->assertSee('helper.person@gmail.com');
        $this->register($token)->assertRedirect(route('staff.invitation.show', ['token' => $token]));
        $this->assertDatabaseMissing('users', ['email' => 'new.staff@gmail.com']);
    }

    public function test_when_the_email_cannot_be_sent_the_admin_sees_the_link_once(): void
    {
        config(['otp.delivery_driver' => 'resend', 'services.resend.key' => null]);
        Http::fake();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'nomail@gmail.com', 'role' => 'adviser', 'expires_in' => 48])
            ->assertSessionHas('invitation_link', fn ($value) => $value['email'] === 'nomail@gmail.com' && $value['reason'] === 'configuration_missing'
                && preg_match('#/invitation/[A-Za-z0-9]{64}$#', $value['link']) === 1);
        $this->assertSame('configuration_missing', StaffInvitation::sole()->delivery_failure);
        $this->assertNull(StaffInvitation::sole()->sent_at);
        $page = $this->get(route('admin.users', ['tab' => 'invitations']))->assertOk()
            ->assertSee('Email sending is not set up on this server.')->assertSee('Copy link')->assertSee('Not delivered');
        $this->assertMatchesRegularExpression('#/invitation/[A-Za-z0-9]{64}#', $page->getContent());
        $this->get(route('admin.users', ['tab' => 'invitations']))->assertDontSee('Copy link');
    }

    public function test_pending_list_hides_used_and_revoked_invitations(): void
    {
        $admin = $this->admin();
        [, $usedToken] = $this->invitation($admin, 'adviser', 'used@gmail.com');
        $this->register($usedToken);
        $this->flushSession();
        [$revoked] = $this->invitation($admin, 'adviser', 'gone@gmail.com');
        app(StaffInvitationService::class)->revoke($admin, $revoked);
        $this->invitation($admin, 'professional', 'waiting@gmail.com');
        $this->actingAs($admin)->get(route('admin.users', ['tab' => 'invitations']))->assertOk()
            ->assertSee('waiting@gmail.com')->assertDontSee('used@gmail.com')->assertDontSee('gone@gmail.com');
        $this->assertSame(1, StaffInvitation::open()->count());
        // Revoking twice is refused.
        $this->post(route('admin.invitations.revoke', $revoked))->assertSessionHas('error');
    }

    public function test_administrator_invitations_alert_the_other_administrators(): void
    {
        $inviter = $this->admin();
        $other = $this->admin();
        [, $token] = $this->invitation($inviter, 'admin', 'next.admin@gmail.com');
        $this->assertTrue(Notification::where('user_account_id', $other->id)->where('title', 'Administrator invitation sent')->exists());
        $this->assertFalse(Notification::where('user_account_id', $inviter->id)->where('title', 'Administrator invitation sent')->exists());
        $this->get(route('staff.invitation.show', ['token' => $token]))->assertSee('two-factor sign-in');
        $this->register($token);
        $this->assertTrue(Notification::where('user_account_id', $other->id)->where('title', 'New Administrator joined')->exists());
    }

    public function test_only_an_active_administrator_can_manage_invitations(): void
    {
        [$invitation] = $this->invitation();
        foreach (['adviser', 'moderator', 'professional', 'helper', 'seeker'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->post(route('admin.invitations.store'), ['email' => $role.'.x@gmail.com', 'role' => 'adviser', 'expires_in' => 48])->assertForbidden();
            $this->post(route('admin.invitations.resend', $invitation))->assertForbidden();
            $this->post(route('admin.invitations.revoke', $invitation))->assertForbidden();
        }
        $this->actingAs($this->admin(['is_active' => false]));
        $this->post(route('admin.invitations.revoke', $invitation));
        $this->assertNull($invitation->fresh()->revoked_at);
        $this->assertSame(1, StaffInvitation::count());
    }
}
