<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\PasswordResetNotification as ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create(['role' => 'moderator']);

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_registered_unknown_and_throttled_addresses_receive_the_same_public_response(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role' => 'moderator']);
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors();
        $message = session('status');
        $this->flushSession();
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status', $message);
        $this->flushSession();
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status', $message);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_delivery_failure_does_not_reveal_account_status(): void
    {
        User::factory()->create(['email' => 'known@example.test', 'role' => 'moderator']);
        Password::shouldReceive('sendResetLink')->once()->andThrow(new \RuntimeException('Private provider details'));
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'known@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'If an account matches that email, a password-reset link will be sent. Please check your inbox and spam folder.');
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create(['role' => 'moderator']);

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create(['role' => 'moderator']);

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }
    public function test_demo_mode_shows_the_reset_link_instead_of_emailing_it(): void
    {
        config(['otp.demo_mode' => true]);
        $this->app['env'] = 'local';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        Notification::fake();
        $user = User::factory()->create(['role' => 'adviser', 'email' => 'demo.adviser@compass.local']);

        $this->get('/forgot-password')->assertOk()->assertSee('the reset link will be shown here');
        $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');
        $link = session('demo_reset.link');
        $this->assertStringStartsWith(url('/reset-password/'), $link);
        Notification::assertNothingSent();

        $this->followRedirects($response)->assertSee('data-demo-reset-link', false)->assertSee('Reset my password');

        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($link, PHP_URL_PATH));
        $this->assertSame($user->email, $query['email']);
        $this->get($link)->assertOk();
        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'StrongPassword123!', 'password_confirmation' => 'StrongPassword123!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('StrongPassword123!', $user->fresh()->password));
    }

    public function test_demo_mode_says_when_no_account_matches_and_is_off_on_the_live_site(): void
    {
        config(['otp.demo_mode' => true]);
        $this->app['env'] = 'local';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.test']);
        $this->assertTrue(session()->has('demo_reset'));
        $this->assertNull(session('demo_reset.link'));
        $this->get('/forgot-password')->assertSee('no active account uses that email');

        $this->app['env'] = 'production';
        $this->assertFalse(\App\Http\Controllers\Auth\PasswordResetLinkController::showsDemoLink());
    }
}
