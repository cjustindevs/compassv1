<?php

namespace Tests\Feature\Auth;

use App\Models\HelpSeeker;
use App\Models\User;
use App\Services\ConsentService;
use App\Services\OtpMailConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['otp.demo_mode' => false, 'otp.delivery_driver' => 'laravel', 'services.resend.key' => null]);
    }

    public function test_demo_otp_is_displayed_without_email_and_still_requires_verification(): void
    {
        config(['otp.demo_mode' => true]);
        Mail::fake();
        $response = $this->postJson(route('registration.otp.send'), ['email' => 'demo-mode@example.com'])->assertOk()->assertJsonPath('demo_mode', true);
        Mail::assertNothingSent();
        preg_match('/Verification code: (\d{6})/', $response->json('message'), $matches);
        $this->assertCount(2, $matches);
        $this->assertNotSame($matches[1], session('registration_otp.hash'));
        $this->postJson(route('registration.otp.verify'), ['otp' => $matches[1]])->assertOk();
        $this->postJson(route('registration.otp.verify'), ['otp' => $matches[1]])->assertStatus(422);
    }

    public function test_production_ignores_demo_flag_and_sends_real_mail_without_disclosing_code(): void
    {
        $this->app->instance('env', 'production');
        config(['otp.demo_mode' => true, 'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.resend.com', 'mail.mailers.smtp.port' => 587,
            'mail.from.address' => 'otp@projectcompass.help', 'mail.from.name' => 'COMPASS Support']);
        $this->withSession(['_token' => 'production-otp'])->withHeader('X-CSRF-TOKEN', 'production-otp');
        config(['services.resend.key' => 'test-only-key']);
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'test-message-id'], 200)]);
        Mail::shouldReceive('send')->never();
        $response = $this->postJson(route('registration.otp.send'), ['email' => 'real-path@example.test'])
            ->assertOk()->assertJsonMissingPath('demo_mode')->assertHeader('Cache-Control', 'no-store, private');
        $html = Http::recorded()[0][0]['html'];
        preg_match('/class="code">\s*([0-9]{6})\s*</', $html, $matches);
        $code = $matches[1];
        $this->assertStringNotContainsString($code, $response->getContent());
        $this->assertTrue(Hash::check($code, session('registration_otp.hash')));
        $this->get(route('register'))->assertOk()->assertDontSee('Demo Mode:');
    }

    public function test_failed_resend_preserves_previous_code_and_releases_cooldown(): void
    {
        config(['mail.default' => 'smtp']);
        $state = ['hash' => Hash::make('234567'), 'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 1];
        Mail::shouldReceive('send')->twice()->andThrow(new \RuntimeException('private transport failure'));
        $this->withSession(['registration_otp' => $state]);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(route('registration.otp.send'), ['email' => 'retry-failure@example.test'])
                ->assertStatus(503)->assertJsonMissingPath('demo_mode')->assertDontSee('private transport failure');
            $this->assertSame($state, session('registration_otp'));
        }
    }

    public function test_nickname_reminder_and_login_spelling_are_consistent(): void
    {
        $this->get(route('seeker.register'))->assertOk()->assertSee('Remember your nickname')
            ->assertSee('<strong id="signin-address">'.session('registration_alias').'@compass.local</strong>', false);
        $this->get(route('login'))->assertOk()->assertSee('placeholder="Nickname@compass.local"', false);
        $user = User::factory()->create(['role' => 'seeker', 'email' => 'demoseeker@compass.local', 'password' => Hash::make('DemoPassword!1'), 'is_active' => true]);
        $this->post(route('login'), ['email' => 'demoseeker@compasslocal', 'password' => 'DemoPassword!1']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_retries_have_a_separate_limit_and_return_to_the_form(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.71']);
        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('registration.alias.shuffle'))->assertOk();
        }
        for ($i = 0; $i < 10; $i++) {
            $this->from(route('register'))->post(route('seeker.onboarding.store'), [])
                ->assertRedirect(route('register'))->assertSessionHasErrors('email');
        }
        $this->post(route('seeker.onboarding.store'), ['age' => 22, 'password' => 'DoNotFlash!1'])
            ->assertRedirect(route('register'))->assertSessionHasErrors('registration');
        $this->assertSame(22, session('_old_input.age'));
        $this->assertNull(session('_old_input.password'));
        $this->travel(61)->seconds();
        $this->from(route('register'))->post(route('seeker.onboarding.store'), [])
            ->assertSessionHasErrors('email');
    }

    public function test_registration_page_has_email_verification_and_shuffle(): void
    {
        $this->get(route('seeker.register'))->assertOk()->assertSee('Email for verification')->assertSee('Shuffle alias');
        $first = session('registration_alias');
        $response = $this->postJson(route('registration.alias.shuffle'))->assertOk();
        $this->assertNotSame($first, $response->json('alias'));
        $this->assertSame(session('registration_alias'), $response->json('alias'));
    }

    public function test_registration_is_three_steps_and_returns_to_the_step_that_needs_attention(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSeeInOrder(['Agree to terms', 'Verify email', 'Set up account'])
            ->assertSee('id="registration-progress-1" data-step="1"  aria-current="step"', false)
            ->assertSee('class="password-checklist"', false)
            ->assertSee('class="registration-verified hidden"', false);

        // Unverified submit: back to step 2 (verify email).
        $this->from(route('register'))->post(route('seeker.onboarding.store'), [])->assertRedirect(route('register'));
        $this->get(route('register'))->assertSee('id="registration-progress-2" data-step="2"  aria-current="step"', false);

        // Verified but a field is wrong: straight to step 3, with the email shown masked.
        $this->withSession(['registration_verified_until' => now()->addMinutes(10)->timestamp, 'registration_verified_email' => 'maria.santos@gmail.com']);
        $this->from(route('register'))->post(route('seeker.onboarding.store'), ['age' => 5])->assertSessionHasErrors('age');
        $this->get(route('register'))
            ->assertSee('id="registration-progress-3" data-step="3"  aria-current="step"', false)
            ->assertSee('m••••••@gmail.com')
            ->assertDontSee('maria.santos@gmail.com');
    }

    public function test_unverified_registration_is_rejected(): void
    {
        $this->post(route('seeker.onboarding.store'), [])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_sent_code_is_hashed_and_can_only_be_verified_once(): void
    {
        $code = null;
        Mail::shouldReceive('send')->once()->andReturnUsing(function ($view, $data, $callback) use (&$code) {
            $code = $data['otp'];
        });
        $this->withSession(['registration_verified_email' => 'verified@example.test', 'registration_verified_until' => now()->addMinutes(10)->timestamp])
            ->postJson(route('registration.otp.send'), ['email' => 'otp-test@example.com'])->assertOk();
        $this->assertNull(session('registration_verified_until'));
        $this->assertNotSame($code, session('registration_otp.hash'));
        $this->postJson(route('registration.otp.send'), ['email' => 'otp-test@example.com'])->assertStatus(429);
        $this->postJson(route('registration.otp.verify'), ['otp' => $code])->assertOk();
        $this->assertGreaterThan(now()->timestamp, session('registration_verified_until'));
        $this->postJson(route('registration.otp.verify'), ['otp' => $code])->assertStatus(422);
    }

    public function test_expired_code_and_attempt_limit_are_enforced(): void
    {
        $state = ['hash' => Hash::make('123456'), 'expires' => now()->timestamp, 'attempts' => 0];
        $this->withSession(['registration_otp' => $state])->postJson(route('registration.otp.verify'), ['otp' => '123456'])->assertStatus(422);
        $state['expires'] = now()->addMinutes(10)->timestamp;
        $this->withSession(['registration_otp' => $state]);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson(route('registration.otp.verify'), ['otp' => '999999'])->assertStatus(422);
        }
        $this->postJson(route('registration.otp.verify'), ['otp' => '123456'])->assertStatus(422);
        $this->assertNull(session('registration_verified_until'));
    }

    public function test_failed_mail_delivery_preserves_previous_verification(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('Unavailable'));
        $this->withSession(['registration_verified_email' => 'verified@example.test', 'registration_verified_until' => now()->addMinutes(10)->timestamp])
            ->postJson(route('registration.otp.send'), ['email' => 'failure-test@example.com'])->assertStatus(503);
        $this->assertNull(session('registration_otp'));
        $this->assertGreaterThan(now()->timestamp, session('registration_verified_until'));
    }

    public function test_two_verified_seekers_can_register_from_the_same_ip(): void
    {
        foreach (['CalmFox101', 'BraveOwl202'] as $alias) {
            $this->withSession([
                'registration_alias' => $alias,
                'registration_verified_email' => strtolower($alias).'@example.test',
                'registration_verified_until' => now()->addMinutes(10)->timestamp,
            ])->post(route('seeker.onboarding.store'), [
                'alias' => $alias, 'age' => 20, 'gender' => 'female',
                'preferred_language' => 'English', 'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'agree_privacy' => 1, 'agree_terms' => 1,
            ])->assertRedirect(route('request.screening'))->assertSessionHasNoErrors();

            $this->assertAuthenticated();
            $this->assertNull(session('registration_verified_until'));

            $seeker = HelpSeeker::where('generated_alias', $alias)->firstOrFail();
            $this->assertSame(2, $seeker->consentRecords()->where('consent_given', true)->count());
            $this->assertSame(
                ['privacy_policy', 'informed_consent'],
                $seeker->consentRecords()->where('consent_given', true)->orderBy('id')->pluck('purpose')->all()
            );
            $this->assertTrue(
                $seeker->consentRecords()->where('consent_given', true)->get()->every(fn ($r) => $r->version === ConsentService::VERSION)
            );
            $this->post('/logout');
        }

        $this->assertSame(2, HelpSeeker::where('registration_ip', '127.0.0.1')->count());
    }

    public function test_registration_persists_the_otp_verification_time(): void
    {
        $this->freezeTime();
        $verifiedAt = now()->copy();
        $this->withSession(['registration_otp' => [
            'email' => 'verified@example.test', 'hash' => Hash::make('123456'), 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
        ]])->postJson(route('registration.otp.verify'), ['otp' => '123456'])->assertOk();
        $this->travel(2)->minutes();
        $this->get(route('register'));
        $this->post(route('seeker.onboarding.store'), [
            'alias' => session('registration_alias'), 'age' => 20, 'gender' => 'female',
            'preferred_language' => 'English', 'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'agree_privacy' => 1, 'agree_terms' => 1,
        ])->assertRedirect(route('request.screening'));
        $user = User::firstOrFail();
        $this->assertSame($verifiedAt->timestamp, $user->email_verified_at->timestamp);
        $this->assertTrue($user->email_verified_at->lt($user->created_at));
        $this->assertNull(session('registration_verified_at'));
    }

    public function test_alias_cannot_be_replaced_with_arbitrary_text(): void
    {
        $this->get(route('register'));
        $this->withSession(['registration_verified_email' => 'verified@example.test', 'registration_verified_until' => now()->addMinutes(10)->timestamp])
            ->post(route('seeker.onboarding.store'), [
                'alias' => 'UnapprovedAlias', 'age' => 20, 'gender' => 'female',
                'preferred_language' => 'English', 'password' => 'StrongPass123!', 'password_confirmation' => 'StrongPass123!',
            ])->assertSessionHasErrors('alias');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_requires_accepting_terms_and_privacy(): void
    {
        $this->withSession(['registration_verified_email' => 'verified@example.test', 'registration_alias' => 'CalmFox900', 'registration_verified_until' => now()->addMinutes(10)->timestamp])
            ->from(route('register'))
            ->post(route('seeker.onboarding.store'), [
                'alias' => 'CalmFox900', 'age' => 20, 'gender' => 'female',
                'preferred_language' => 'English', 'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])->assertRedirect(route('register'))->assertSessionHasErrors(['agree_privacy', 'agree_terms']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_transient_smtp_failure_retries_with_the_same_code(): void
    {
        config(['mail.default' => 'smtp']);
        $firstCode = null;
        $attempts = 0;
        Mail::shouldReceive('send')->twice()->andReturnUsing(function ($view, $data) use (&$firstCode, &$attempts) {
            $attempts++;
            if ($attempts === 1) {
                $firstCode = $data['otp'];
                throw new TransportException('Connection timed out');
            }
            $this->assertSame($firstCode, $data['otp']);
        });
        $this->postJson(route('registration.otp.send'), ['email' => 'retry@example.com'])->assertOk();
        $this->postJson(route('registration.otp.verify'), ['otp' => $firstCode])->assertOk();
    }

    public function test_rejected_smtp_login_is_clear_and_does_not_lock_resending(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('send')->twice()->andThrow(new TransportException('535 authentication rejected secret-should-not-be-returned'));
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(route('registration.otp.send'), ['email' => 'auth-failure@example.com'])
                ->assertStatus(503)->assertJsonPath('message', 'The email provider rejected the server login. The administrator needs to update the mail credentials before OTP can be sent.')->assertDontSee('secret-should-not-be-returned');
        }
        $this->assertNull(session('registration_otp'));
    }

    public function test_production_missing_api_key_never_returns_a_code_or_claims_delivery(): void
    {
        $this->app->instance('env', 'production');
        $this->withSession(['_token' => 'hosted-csrf-test'])->withHeader('X-CSRF-TOKEN', 'hosted-csrf-test');
        config(['mail.default' => 'log', 'otp.demo_mode' => true]);
        Mail::shouldReceive('send')->never();
        $this->postJson(route('registration.otp.send'), ['email' => 'hosted@example.test'])
            ->assertStatus(503)->assertJsonMissingPath('debug_otp');
        $this->assertNull(session('registration_otp'));
        $this->assertFalse(RateLimiter::tooManyAttempts('registration-otp:'.hash('sha256', 'hosted@example.test'), 1));
    }

    public function test_log_fallback_is_not_a_delivery_capable_configuration(): void
    {
        config(['mail.mailers.failover' => ['transport' => 'failover', 'mailers' => ['smtp', 'log']]]);
        $this->assertFalse(app(OtpMailConfiguration::class)->canDeliver('failover'));
        $this->assertTrue(app(OtpMailConfiguration::class)->canDeliver('smtp'));
    }

    public function test_registration_otp_urls_are_same_origin_behind_https_proxy(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee(json_encode('/api/send-otp'), false)
            ->assertSee(json_encode('/api/verify-otp'), false)
            ->assertDontSee('http://127.0.0.1:8000/api/send-otp',false);
    }
}
