<?php

namespace Tests\Feature;

use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Administrator two-factor sign-in, idle sign-out and failed sign-in alerts. */
class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'StrongPass!2026';

    private function tf(): TwoFactorService
    {
        return app(TwoFactorService::class);
    }

    private function admin(array $state = []): User
    {
        return User::factory()->create(['role' => 'admin', 'password' => self::PASSWORD] + $state);
    }

    private function withTwoFactor(User $user): array
    {
        $secret = $this->tf()->generateSecret();
        [$plain, $hashes] = $this->tf()->newRecoveryCodes();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => $hashes, 'two_factor_confirmed_at' => now()])->save();

        return [$secret, $plain];
    }

    public function test_codes_match_the_rfc_6238_test_values(): void
    {
        $secret = $this->tf()->base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, $this->tf()->codeAt($secret, $time));
        }
    }

    public function test_admin_sets_up_two_factor_and_sees_recovery_codes_once(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.two-factor'))->assertOk()->assertSee('Set it up')->assertSee('<svg', false);
        $secret = session('two_factor_setup_secret');
        $this->assertNotEmpty($secret);

        $this->post(route('admin.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($admin->fresh()->hasTwoFactor());

        $this->post(route('admin.two-factor.confirm'), ['code' => $this->tf()->codeAt($secret, now()->timestamp)])->assertRedirect(route('admin.two-factor'));
        $response = $this->get(route('admin.two-factor'))->assertOk()
            ->assertSee('Your recovery codes')->assertSee('Two-factor sign-in is on.');
        $this->assertTrue($admin->fresh()->hasTwoFactor());
        $this->assertCount(8, $admin->fresh()->two_factor_recovery_codes);
        $this->assertMatchesRegularExpression('/[A-Z2-9]{4}-[A-Z2-9]{4}/', $response->getContent());
        $this->assertStringNotContainsString($secret, (string) DB::table('users')->where('id', $admin->id)->value('two_factor_secret'), 'Secret is encrypted at rest.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor_enabled', 'user_account_id' => $admin->id]);

        $this->get(route('admin.two-factor'))->assertOk()->assertDontSee('Your recovery codes')->assertSee('unused recovery codes', false);
        // Reloading the old form address leads back to the page, never a "Method Not Allowed" error.
        $this->get('/admin/two-factor/confirm')->assertRedirect(route('admin.two-factor'));
        $this->get('/admin/two-factor/recovery-codes')->assertRedirect(route('admin.two-factor'));
        $this->get(route('admin.settings'))->assertOk()->assertSee('Two-factor sign-in')->assertSee(route('admin.two-factor'), false);
    }

    public function test_sign_in_goes_to_the_dashboard_even_when_the_two_factor_page_was_remembered(): void
    {
        $admin = $this->admin();
        [$secret] = $this->withTwoFactor($admin);

        // Opening the two-factor page while signed out (a reloaded tab) makes sign-in remember it.
        $this->get('/admin/two-factor/confirm')->assertRedirect(route('login'));
        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.challenge.store'), ['code' => $this->tf()->codeAt($secret, now()->timestamp)])
            ->assertRedirect(route('admin.dashboard'));

        // Other remembered pages are still honoured.
        $this->post(route('logout'));
        $this->travel(15)->minutes();
        $this->get(route('admin.users'))->assertRedirect(route('login'));
        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.challenge.store'), ['code' => $this->tf()->codeAt($secret, now()->timestamp)])
            ->assertRedirect(route('admin.users'));
    }

    public function test_sign_in_asks_for_the_code_and_a_used_code_cannot_be_replayed(): void
    {
        $admin = $this->admin();
        [$secret] = $this->withTwoFactor($admin);

        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Enter your code');
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $this->post(route('two-factor.challenge.store'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor_failed', 'user_account_id' => $admin->id]);

        $code = $this->tf()->codeAt($secret, now()->timestamp);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ADMIN_LOGIN_SUCCEEDED', 'user_account_id' => $admin->id]);

        // The same code cannot be used again (for example by someone who saw it).
        auth()->logout();
        DB::table('sessions')->delete();
        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $admin = $this->admin();
        [, $codes] = $this->withTwoFactor($admin);
        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => strtolower($codes[0])])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);

        auth()->logout();
        DB::table('sessions')->delete();
        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_the_held_sign_in_expires_after_five_minutes(): void
    {
        $admin = $this->admin();
        [$secret] = $this->withTwoFactor($admin);
        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $this->travel(6)->minutes();
        $this->post(route('two-factor.challenge.store'), ['code' => $this->tf()->codeAt($secret, now()->timestamp)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_when_required_an_admin_without_two_factor_is_sent_to_setup(): void
    {
        config(['compass.admin_two_factor_required' => true]);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.users'))->assertRedirect(route('admin.two-factor'));
        $this->getJson(route('admin.users'))->assertForbidden();
        // Required setup is a focused page: no Admin sidebar or search, and a way to sign out.
        $this->get(route('admin.two-factor'))->assertOk()
            ->assertSee('Set up two-factor sign-in')->assertSee('<svg', false)
            ->assertSee(route('logout'), false)
            ->assertDontSee('admin-sidebar', false)->assertDontSee('Search sessions, helpers', false);

        // Right after turning it on, the same focused page shows the recovery codes and the way on.
        $secret = session('two_factor_setup_secret');
        $this->post(route('admin.two-factor.confirm'), ['code' => $this->tf()->codeAt($secret, now()->timestamp)])->assertRedirect(route('admin.two-factor'));
        $this->get(route('admin.two-factor'))->assertOk()
            ->assertSee('Save your recovery codes')->assertSee(route('admin.dashboard'), false)
            ->assertDontSee('Search sessions, helpers', false);
        $this->get(route('admin.users'))->assertOk();

        // Other roles are not affected.
        $seeker = User::factory()->create(['role' => 'seeker']);
        HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'QuietLake4']);
        $this->actingAs($seeker)->get(route('seeker.journal'))->assertOk();
    }

    public function test_two_factor_cannot_be_turned_off_when_required_but_can_when_optional(): void
    {
        $admin = $this->admin();
        [$secret] = $this->withTwoFactor($admin);
        config(['compass.admin_two_factor_required' => true]);
        $this->actingAs($admin)->get(route('admin.two-factor'))->assertOk()->assertDontSee('Turn off two-factor');
        $this->delete(route('admin.two-factor.disable'), ['password' => self::PASSWORD, 'code' => $this->tf()->codeAt($secret, now()->timestamp)])
            ->assertSessionHasErrors('disable');
        $this->assertTrue($admin->fresh()->hasTwoFactor());

        config(['compass.admin_two_factor_required' => false]);
        $this->travel(31)->seconds();
        $this->delete(route('admin.two-factor.disable'), ['password' => 'wrong', 'code' => $this->tf()->codeAt($secret, now()->timestamp)])->assertSessionHasErrors('password');
        $this->delete(route('admin.two-factor.disable'), ['password' => self::PASSWORD, 'code' => $this->tf()->codeAt($secret, now()->timestamp)])
            ->assertRedirect(route('admin.two-factor'));
        $this->assertFalse($admin->fresh()->hasTwoFactor());
        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor_disabled']);
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $admin = $this->admin();
        [$secret, $old] = $this->withTwoFactor($admin);
        $this->actingAs($admin)->post(route('admin.two-factor.recovery-codes'), ['code' => $this->tf()->codeAt($secret, now()->timestamp)])
            ->assertRedirect(route('admin.two-factor'));
        $this->get(route('admin.two-factor'))->assertOk()->assertSee('New recovery codes made.');
        $this->assertFalse($this->tf()->useRecoveryCode($admin->fresh(), $old[0]));
        $this->assertCount(8, $admin->fresh()->two_factor_recovery_codes);
    }

    public function test_an_idle_admin_is_signed_out_after_thirty_minutes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.users'))->assertOk();
        $this->travel(20)->minutes();
        $this->get(route('admin.users'))->assertOk();
        $this->travel(31)->minutes();
        $this->get(route('admin.users'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_idle_sign_out', 'user_account_id' => $admin->id]);
    }

    public function test_repeated_failed_admin_sign_ins_alert_the_other_admins_once(): void
    {
        Cache::flush();
        $target = $this->admin(['email' => 'target.admin@gmail.com']);
        $other = $this->admin();
        for ($i = 0; $i < 7; $i++) {
            $this->post('/login', ['email' => 'target.admin@gmail.com', 'password' => 'WrongPass!'.$i]);
            \Illuminate\Support\Facades\RateLimiter::clear(strtolower('target.admin@gmail.com').'|127.0.0.1');
        }
        $this->assertSame(1, Notification::where('user_account_id', $other->id)->where('title', 'Failed Administrator sign-ins')->count());
        $this->assertSame(0, Notification::where('user_account_id', $target->id)->where('title', 'Failed Administrator sign-ins')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_signin_alert', 'user_account_id' => $target->id]);
    }

    public function test_staff_without_two_factor_sign_in_as_before(): void
    {
        $helper = User::factory()->create(['role' => 'helper', 'password' => self::PASSWORD]);
        $this->post('/login', ['email' => $helper->email, 'password' => self::PASSWORD])->assertRedirect(route('helper.dashboard'));
        $this->assertAuthenticatedAs($helper);
    }
}
