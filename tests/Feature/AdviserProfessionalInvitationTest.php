<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\StaffAgreement;
use App\Services\StaffInvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Advisers invite Psychology Professionals; an Administrator checks the license and approves the account. */
class AdviserProfessionalInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'StrongPass!2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['otp.delivery_driver' => 'resend', 'services.resend.key' => 'test-only-key',
            'mail.from.address' => 'compass@example.org', 'mail.from.name' => 'COMPASS']);
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'email-123'], 200)]);
    }

    private function adviser(array $attributes = []): User
    {
        $user = User::factory()->create(['role' => 'adviser', 'name' => 'Paolo Reyes'] + $attributes);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Paolo', 'last_name' => 'Reyes', 'email' => $user->email]);

        return $user;
    }

    /** @return array{0: StaffInvitation, 1: string} */
    private function invite(User $adviser, string $email = 'dr.santos@gmail.com'): array
    {
        $this->actingAs($adviser)->post(route('adviser.professionals.invite'), ['email' => $email, 'expires_in' => 48])
            ->assertRedirect(route('adviser.professionals'))->assertSessionHas('success');
        $invitation = StaffInvitation::where('email', $email)->sole();
        $sent = collect(Http::recorded())->last()[0]->data()['html'];
        preg_match('#/invitation/([A-Za-z0-9]{64})#', $sent, $m);
        auth()->logout();

        return [$invitation, $m[1]];
    }

    private function register(string $token, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('staff.invitation.accept', ['token' => $token]), $overrides + [
            'first_name' => 'Lara', 'last_name' => 'Santos', 'license_number' => 'PRC-0045123', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    public function test_the_professionals_page_lists_hours_caseload_and_the_invite_button(): void
    {
        $adviser = $this->adviser();
        $user = User::factory()->create(['role' => 'professional']);
        PsychologyProfessional::create(['user_account_id' => $user->id, 'first_name' => 'Ana', 'last_name' => 'Lim', 'email' => $user->email,
            'weekly_availability' => ['mon' => ['start' => '09:00', 'end' => '17:00']], 'max_caseload' => 5]);

        $this->actingAs($adviser)->get(route('adviser.professionals'))->assertOk()
            ->assertSee('Invite a Professional')->assertSee('Ana Lim')->assertSee('0 of 5 Seekers')->assertSee('Mon 9:00 AM')
            ->assertSee('Your pending invitations (0)')->assertSee(route('adviser.professionals'), false);
        $this->get(route('adviser.dashboard'))->assertSee('Professionals');
    }

    public function test_an_adviser_invites_a_professional_who_registers_with_a_license_and_waits_for_approval(): void
    {
        $adviser = $this->adviser();
        $admin = User::factory()->create(['role' => 'admin']);
        [$invitation, $token] = $this->invite($adviser);

        $this->assertSame('professional', $invitation->role);
        $this->assertTrue($invitation->requires_approval);
        $this->assertSame($adviser->id, $invitation->invited_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_sent', 'user_account_id' => $adviser->id]);

        $this->get(route('staff.invitation.show', ['token' => $token]))->assertOk()
            ->assertSee('Adviser Paolo Reyes invited you to COMPASS')->assertSee('Professional license number');
        $this->register($token, ['license_number' => ''])->assertSessionHasErrors('license_number');

        $this->register($token)->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your account request is waiting for an Administrator to approve it. We will email you once it is approved.');
        $user = User::where('email', 'dr.santos@gmail.com')->sole();
        $this->assertSame('pending', $user->approval_status);
        $this->assertFalse($user->is_active);
        $this->assertSame('PRC-0045123', PsychologyProfessional::where('user_account_id', $user->id)->value('license_number'));
        $this->assertDatabaseHas('notifications', ['user_account_id' => $admin->id, 'title' => 'Professional waiting for approval',
            'message' => 'Adviser Paolo Reyes invited a Professional. Check their license and approve.']);
        $this->assertTrue(Notification::where('user_account_id', $adviser->id)->where('title', 'Invitation accepted')->exists());

        $this->post('/login', ['email' => 'dr.santos@gmail.com', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Your account request is waiting for an Administrator to approve it. We will email you once it is approved.']);
        $this->assertGuest();

        $this->actingAs($admin)->get(route('admin.users'))->assertOk()
            ->assertSee('Invited by Adviser Paolo Reyes')->assertSee('PRC-0045123');
        $this->post(route('admin.users.approve', $user))->assertRedirect();
        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $adviser->id, 'title' => 'Professional approved']);

        $this->actingAs($adviser)->get(route('adviser.professionals'))->assertSee('Lara Santos')->assertSee('Active');

        // Like every staff member, the new Professional accepts the confidentiality agreement at first sign-in.
        app(StaffAgreement::class)->save('Keep every Seeker\'s information private.', $admin);
        $this->assertTrue(app(StaffAgreement::class)->needsAcceptance($user->fresh()));
    }

    public function test_the_adviser_is_told_when_the_administrator_does_not_approve(): void
    {
        $adviser = $this->adviser();
        [, $token] = $this->invite($adviser);
        $this->register($token);
        $user = User::where('email', 'dr.santos@gmail.com')->sole();

        $this->actingAs(User::factory()->create(['role' => 'admin', 'name' => 'Ana Admin']))
            ->post(route('admin.users.reject', $user), ['reason' => 'License could not be verified.'])->assertRedirect();

        $this->assertDatabaseHas('notifications', ['user_account_id' => $adviser->id, 'title' => 'Professional not approved',
            'message' => "Ana Admin did not approve Lara Santos's Psychology Professional account. Note: License could not be verified."]);
    }

    public function test_advisers_invite_professionals_only_and_manage_only_their_own_invitations(): void
    {
        $adviser = $this->adviser();
        $other = $this->adviser(['name' => 'Other Adviser']);
        $service = app(StaffInvitationService::class);

        foreach (['adviser', 'admin'] as $role) {
            try {
                $service->invite($adviser, $role.'.person@gmail.com', $role, 48);
                $this->fail('An Adviser invited a '.$role);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        [$invitation] = $this->invite($adviser);
        $this->actingAs($other)->post(route('adviser.professionals.revoke', $invitation))->assertForbidden();
        $this->actingAs($other)->post(route('adviser.professionals.resend', $invitation))->assertForbidden();
        $this->assertNull($invitation->fresh()->revoked_at);
        $this->actingAs($other)->get(route('adviser.professionals'))->assertSee('Your pending invitations (0)');

        $this->actingAs($adviser)->get(route('adviser.professionals'))->assertSee('dr.santos@gmail.com');
        $this->post(route('adviser.professionals.revoke', $invitation))->assertSessionHas('success');
        $this->assertNotNull($invitation->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_revoked', 'user_account_id' => $adviser->id]);
    }

    public function test_an_email_with_an_account_is_refused_and_inactive_advisers_cannot_invite(): void
    {
        $adviser = $this->adviser();
        User::factory()->create(['email' => 'taken@gmail.com']);
        $this->actingAs($adviser)->post(route('adviser.professionals.invite'), ['email' => 'taken@gmail.com', 'expires_in' => 48])
            ->assertSessionHasErrorsIn('invite', 'email');
        $this->post(route('adviser.professionals.invite'), ['email' => 'week@gmail.com', 'expires_in' => 168])
            ->assertSessionHasErrorsIn('invite', 'expires_in');

        $adviser->update(['is_active' => false]);
        $this->actingAs($adviser->fresh())->post(route('adviser.professionals.invite'), ['email' => 'new@gmail.com', 'expires_in' => 48]);
        $this->assertSame(0, StaffInvitation::count());
    }

    public function test_links_stop_working_when_the_inviting_adviser_is_deactivated_and_survive_an_administrator_resend(): void
    {
        $adviser = $this->adviser();
        [$invitation, $token] = $this->invite($adviser);

        app(StaffInvitationService::class)->resend(User::factory()->create(['role' => 'admin']), $invitation);
        $this->assertSame($adviser->id, $invitation->fresh()->invited_by);
        $this->assertTrue($invitation->fresh()->requires_approval);

        $adviser->update(['is_active' => false]);
        $this->assertSame('inviter_inactive', app(StaffInvitationService::class)->problem($invitation->fresh()));
    }

    public function test_an_adviser_can_send_at_most_ten_invitations_an_hour(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser);
        foreach (range(1, 10) as $i) {
            $this->post(route('adviser.professionals.invite'), ['email' => 'not-an-email-'.$i, 'expires_in' => 48])->assertRedirect();
        }
        $this->post(route('adviser.professionals.invite'), ['email' => 'pro11@gmail.com', 'expires_in' => 48])->assertStatus(429);
    }
}
