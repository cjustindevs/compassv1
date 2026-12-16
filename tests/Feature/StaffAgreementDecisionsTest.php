<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\AuditLog;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\Session;
use App\Models\StaffAgreementAcceptance;
use App\Models\StaffAgreementDecision;
use App\Models\User;
use App\Services\HelperEligibilityService;
use App\Services\StaffAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** The P-DAF Volunteer Agreement: loaded on deploy, asked again after a password reset, accept or decline, and notices. */
class StaffAgreementDecisionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role = 'helper', array $attributes = []): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true] + $attributes);
    }

    private function agreement(): StaffAgreement
    {
        return app(StaffAgreement::class);
    }

    private function loadDefault(): void
    {
        $this->artisan('compass:staff-agreement', ['--load-default' => true])->assertSuccessful();
    }

    private function agreed(): array
    {
        return ['agree' => '1', 'version' => $this->agreement()->version()];
    }

    public function test_deploy_loads_the_pdaf_agreement_only_when_no_text_is_set(): void
    {
        $this->loadDefault();
        $text = (string) $this->agreement()->text();
        $this->assertStringContainsString('Volunteer Agreement: Anonymity, Confidentiality, and Non-Disclosure', $text);
        $this->assertStringContainsString('#### 4.9. Representation and Conduct Outside Sessions', $text);
        $this->assertStringNotContainsString('4.10', $text);
        $this->assertStringContainsString('By signing below, the volunteer confirms that they have:', $text);
        $this->assertStringContainsString('Cybelle Alexis A. Gayeta', $text);

        $this->agreement()->save('Edited by an Administrator.', null);
        $this->artisan('compass:staff-agreement', ['--load-default' => true])
            ->expectsOutput('An agreement text is already set; it was kept.')->assertSuccessful();
        $this->assertSame('Edited by an Administrator.', $this->agreement()->text());
    }

    public function test_headings_are_bold_and_html_in_the_text_is_never_run(): void
    {
        $this->agreement()->save("## 1. Anonymity\n**Client** – someone who asks for support.\n<script>alert(1)</script>", null);
        $this->actingAs($this->staff())->get(route('staff-agreement.show'))->assertOk()
            ->assertSee('<h2>1. Anonymity</h2>', false)
            ->assertSee('<strong>Client</strong>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('Please read it before you start.')
            ->assertSee('I do not agree')
            ->assertSee('Sign out without deciding');
    }

    public function test_a_password_reset_asks_staff_again_and_the_new_acceptance_is_kept_as_history(): void
    {
        $this->loadDefault();
        $helper = $this->staff();
        $this->actingAs($helper)->post(route('staff-agreement.accept'), $this->agreed())->assertRedirect(route('helper.dashboard'));
        auth()->logout();

        $token = Password::broker()->createToken($helper);
        $this->post(route('password.store'), ['token' => $token, 'email' => $helper->email,
            'password' => 'Fresh#Pass2026', 'password_confirmation' => 'Fresh#Pass2026'])->assertSessionHasNoErrors();
        $this->assertNotNull($helper->fresh()->staff_agreement_due_at);

        $this->actingAs($helper->fresh())->get('/dashboard')->assertRedirect(route('staff-agreement.show'));
        $this->get(route('staff-agreement.show'))->assertSee('Asked again because your password was reset.');
        $this->post(route('staff-agreement.accept'), $this->agreed())->assertRedirect(route('helper.dashboard'));

        $this->assertNull($helper->fresh()->staff_agreement_due_at);
        $this->assertSame(1, StaffAgreementAcceptance::count());
        $this->assertSame(['password_reset', 'new'], StaffAgreementDecision::where('user_account_id', $helper->id)
            ->latest('decided_at')->latest('id')->pluck('reason')->all());
        $this->get('/dashboard')->assertRedirect(route('helper.dashboard'));
    }

    public function test_a_seekers_password_reset_never_asks_for_the_staff_agreement(): void
    {
        $this->loadDefault();
        $seeker = $this->staff('seeker');
        $this->agreement()->requireAgain($seeker);
        $this->assertNull($seeker->fresh()->staff_agreement_due_at);
    }

    public function test_accepting_shows_a_notice_and_the_decision_appears_in_settings(): void
    {
        $this->loadDefault();
        $moderator = $this->staff('moderator');
        \App\Models\Moderator::create(['user_account_id' => $moderator->id, 'first_name' => 'Mona', 'last_name' => 'Cruz', 'email' => $moderator->email]);

        $this->actingAs($moderator)->post(route('staff-agreement.accept'), $this->agreed())
            ->assertRedirect(route('moderator.dashboard'))
            ->assertSessionHas('success', fn ($message) => str_starts_with($message, 'You accepted the confidentiality agreement on ')
                && str_ends_with($message, 'You can read it anytime in Settings.'));
        $this->assertDatabaseHas('notifications', ['user_account_id' => $moderator->id, 'title' => 'Confidentiality agreement accepted']);

        $this->get(route('moderator.settings'))->assertOk()->assertSee('Confidentiality agreement')->assertSee('Accepted')->assertSee('Read the agreement');
        $this->get(route('staff-agreement.view'))->assertOk()->assertSee('PROJECT DIAL-A-FRIEND')->assertSee('first time');
    }

    public function test_declining_signs_the_person_out_tells_the_administrators_and_asks_again_next_time(): void
    {
        $this->loadDefault();
        $admin = $this->staff('admin');
        $adviser = $this->staff('adviser', ['name' => 'Camille Santos']);

        $this->actingAs($adviser)->post(route('staff-agreement.decline'), ['version' => $this->agreement()->version()])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', fn ($message) => str_starts_with($message, 'You did not accept the confidentiality agreement, so you were signed out.'));
        $this->assertGuest();
        $this->assertDatabaseHas('staff_agreement_decisions', ['user_account_id' => $adviser->id, 'decision' => 'declined', 'reason' => 'new']);
        $this->assertSame(0, StaffAgreementAcceptance::count());
        $this->assertTrue(AuditLog::where('action', 'staff_agreement_declined')->where('user_account_id', $adviser->id)->exists());
        $notice = Notification::where('user_account_id', $admin->id)->where('title', 'Confidentiality agreement not accepted')->firstOrFail();
        $this->assertStringContainsString('Camille Santos (Adviser) did not accept the confidentiality agreement', $notice->message);
        $this->assertTrue($adviser->fresh()->is_active);

        $this->actingAs($adviser->fresh())->get('/dashboard')->assertRedirect(route('staff-agreement.show'));
        $this->get(route('staff-agreement.show'))->assertSee('Asked again because you did not accept it last time.');

        $this->actingAs($admin)->get(route('admin.configuration'))->assertOk()
            ->assertSee('Who has decided')->assertSee('Camille Santos')->assertSee('Did not accept');
    }

    public function test_a_helper_in_a_live_session_cannot_decline_until_it_ends(): void
    {
        $this->loadDefault();
        [$helper] = $this->helper();
        $seekerUser = $this->staff('seeker');
        $seeker = \App\Models\HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'Calm'.$seekerUser->id]);
        Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_status' => 'active', 'session_type' => 'chat', 'created_date' => now()]);

        $this->actingAs($helper->user)->from(route('staff-agreement.show'))
            ->post(route('staff-agreement.decline'), ['version' => $this->agreement()->version()])
            ->assertSessionHasErrors('decision');
        $this->assertAuthenticated();
        $this->assertSame(0, StaffAgreementDecision::count());
    }

    public function test_a_helper_is_not_matched_until_the_agreement_is_accepted(): void
    {
        [$helper] = $this->helper();
        $reason = 'The confidentiality agreement has not been accepted yet.';
        $this->assertNotContains($reason, app(HelperEligibilityService::class)->reasons($helper));

        $this->loadDefault();
        $this->assertContains($reason, app(HelperEligibilityService::class)->reasons($helper->fresh()));

        $this->actingAs($helper->user)->post(route('staff-agreement.accept'), $this->agreed());
        $this->assertNotContains($reason, app(HelperEligibilityService::class)->reasons($helper->fresh()));
    }

    public function test_background_requests_continue_while_the_agreement_waits(): void
    {
        $this->loadDefault();
        $this->actingAs($this->staff())->getJson(route('notifications.unread-count'))->assertOk();
    }

    /** @return array{0: Helper} */
    private function helper(): array
    {
        $adviserUser = $this->staff('adviser');
        $adviser = Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Ada', 'last_name' => 'Reyes', 'email' => $adviserUser->email]);
        $user = $this->staff();

        return [Helper::create(['user_account_id' => $user->id, 'adviser_id' => $adviser->id, 'first_name' => 'Hal', 'last_name' => 'Cruz', 'email' => $user->email])];
    }
}
