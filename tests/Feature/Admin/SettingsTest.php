<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\ActiveSessionCatalog;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_the_shared_login(): void
    {
        $this->get(route('admin.settings'))
            ->assertRedirect(route('login'));
    }

    public function test_non_administrator_cannot_access_admin_settings(): void
    {
        $helper = User::factory()->create(['role' => 'helper']);

        $this->actingAs($helper)
            ->get(route('admin.settings'))
            ->assertRoleBlocked();
    }

    public function test_administrator_can_view_settings_in_the_shared_admin_layout(): void
    {
        $administrator = User::factory()->create([
            'name' => 'Amelia Santos',
            'role' => 'admin',
            'email_notifications' => true,
            'show_email' => true,
            'allow_data_research' => false,
            'dark_mode' => true,
        ]);

        $response = $this->actingAs($administrator)
            ->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh) AppleWebKit Safari/605.1.15')
            ->get(route('admin.settings'));

        $response
            ->assertOk()
            ->assertSee('COMPASS')
            ->assertSee('title="Profile and settings"', false)
            ->assertSee('class="sidebar-logout-button"', false)
            ->assertSee(route('admin.settings'))
            ->assertSee(route('logout'))
            ->assertSee('Personalize your workspace and safeguard your account.')
            ->assertSee('Appearance')
            ->assertSee('Notifications')
            ->assertSee('Privacy')
            ->assertSee('Security')
            ->assertSee('Language')
            ->assertSee('data-settings-default-theme="dark"', false)
            ->assertSee('data-setting-key="email_notifications"', false)
            ->assertSee('data-setting-key="show_email"', false)
            ->assertDontSee('Emergency SMS')->assertDontSee('<select disabled>', false)
            ->assertSee('Two-factor sign-in')
            ->assertSee(route('admin.two-factor'), false)
            ->assertSee('English')
            ->assertSee('Safari on macOS')
            ->assertSee('Only this device is signed in.')
            ->assertSee(route('password.update'))
            ->assertSee(route('admin.settings.preference.update'))
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Sign out other sessions');
    }

    public function test_administrator_can_sign_out_every_other_session_with_their_password(): void
    {
        $administrator = User::factory()->create(['role' => 'admin', 'password' => 'Synthetic#Pass1']);
        $other = User::factory()->create(['role' => 'adviser']);
        $row = fn (string $id, int $user) => \Illuminate\Support\Facades\DB::table('sessions')->insert(['id' => $id, 'user_id' => $user,
            'ip_address' => null, 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0', 'payload' => '', 'last_activity' => now()->timestamp]);
        $row('lost-laptop', $administrator->id);
        $row('api-synthetic', $administrator->id);
        $row('someone-else', $other->id);

        $this->actingAs($administrator)->from(route('admin.settings'))
            ->post(route('admin.settings.sessions.sign-out-others'), ['current_password' => 'Wrong#Pass1'])
            ->assertSessionHasErrorsIn('signOutSessions', 'current_password');
        $this->assertSame(2, \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $administrator->id)->count());

        $this->post(route('admin.settings.sessions.sign-out-others'), ['current_password' => 'Synthetic#Pass1'])
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHas('profile_status', 'Signed out of 2 other sessions. Only this device is signed in now.');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $administrator->id)->count());
        $this->assertTrue(\Illuminate\Support\Facades\DB::table('sessions')->where('id', 'someone-else')->exists(), 'Other accounts are untouched.');
        $this->assertDatabaseHas('audit_logs', ['user_account_id' => $administrator->id, 'action' => 'admin_sessions_signed_out']);
    }

    public function test_changing_a_password_signs_out_the_accounts_other_devices(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'password' => 'Synthetic#Pass1']);
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id' => 'old-device', 'user_id' => $user->id, 'ip_address' => null,
            'user_agent' => 'Mozilla/5.0', 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($user)->from(route('admin.settings'))->put(route('password.update'), [
            'current_password' => 'Synthetic#Pass1', 'password' => 'Changed#Pass2', 'password_confirmation' => 'Changed#Pass2',
        ])->assertSessionHasNoErrors();
        $this->assertFalse(\Illuminate\Support\Facades\DB::table('sessions')->where('id', 'old-device')->exists());
    }

    public function test_administrator_can_persist_supported_account_preferences(): void
    {
        $administrator = User::factory()->create([
            'role' => 'admin',
            'email_notifications' => true,
            'show_email' => false,
        ]);

        $this->actingAs($administrator)
            ->patchJson(route('admin.settings.preference.update'), [
                'setting' => 'email_notifications',
                'enabled' => false,
            ])
            ->assertOk()
            ->assertJson([
                'saved' => true,
                'setting' => 'email_notifications',
                'enabled' => false,
            ]);

        $this->actingAs($administrator)
            ->patchJson(route('admin.settings.preference.update'), [
                'setting' => 'show_email',
                'enabled' => true,
            ])
            ->assertOk();

        $administrator->refresh();
        $this->assertFalse($administrator->email_notifications);
        $this->assertTrue($administrator->show_email);
    }

    public function test_unsupported_preference_is_rejected_without_mutating_user(): void
    {
        $administrator = User::factory()->create([
            'role' => 'admin',
            'email_notifications' => true,
        ]);

        $this->actingAs($administrator)
            ->patchJson(route('admin.settings.preference.update'), [
                'setting' => 'two_factor_authentication',
                'enabled' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('setting');

        $this->assertTrue($administrator->refresh()->email_notifications);
    }

    public function test_admin_password_change_uses_real_password_flow_and_is_audited(): void
    {
        $administrator = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('password'),
        ]);

        $response = $this->actingAs($administrator)
            ->from(route('admin.settings'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'SecurePass!2026',
                'password_confirmation' => 'SecurePass!2026',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings'));

        $this->assertTrue(Hash::check('SecurePass!2026', $administrator->refresh()->password));
        $audit = AuditLog::query()->where('action', AuditLogger::PASSWORD_CHANGED)->sole();
        $this->assertSame($administrator->id, $audit->user_account_id);
        $this->assertSame('authentication', $audit->module);
        $this->assertStringNotContainsString('SecurePass!2026', (string) $audit->description);
    }

    public function test_active_session_review_uses_non_sensitive_session_metadata(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->app->instance(ActiveSessionCatalog::class, new class extends ActiveSessionCatalog
        {
            public function sessions(Request $request, User $user): Collection
            {
                return collect([
                    [
                        'id' => 'hashed-current-id',
                        'device' => 'Chrome on macOS',
                        'current' => true,
                        'lastActiveLabel' => 'Active now',
                        'lastActiveIso' => '2026-08-14T09:00:00+08:00',
                        'lastActiveTitle' => 'August 14, 2026 at 09:00 AM',
                    ],
                    [
                        'id' => 'hashed-other-id',
                        'device' => 'Safari on iOS',
                        'current' => false,
                        'lastActiveLabel' => 'Last active 2 hours ago',
                        'lastActiveIso' => '2026-08-14T07:00:00+08:00',
                        'lastActiveTitle' => 'August 14, 2026 at 07:00 AM',
                    ],
                ]);
            }
        });

        $this->actingAs($administrator)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('You are signed in on 2')
            ->assertSee('devices.')
            ->assertSee('Chrome on macOS')
            ->assertSee('Safari on iOS')
            ->assertSee('Read only')
            ->assertDontSee('192.168.')
            ->assertDontSee('session payload');
    }

    public function test_session_provider_failure_keeps_settings_available(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->app->instance(ActiveSessionCatalog::class, new class extends ActiveSessionCatalog
        {
            public function sessions(Request $request, User $user): Collection
            {
                throw new RuntimeException('private-session-storage-path');
            }
        });

        $this->actingAs($administrator)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Other session records are temporarily unavailable.')
            ->assertSee('Other session records could not be loaded.')
            ->assertDontSee('private-session-storage-path');
    }

    public function test_administrator_manages_own_profile_from_settings(): void
    {
        $administrator = User::factory()->create([
            'name' => 'Amelia Santos',
            'email' => 'amelia.admin@example.test',
            'role' => 'admin',
            'password' => Hash::make('password'),
        ]);
        User::factory()->create(['email' => 'taken@example.test']);

        // The profile page of other roles sends an Administrator to Settings, which opens with Profile.
        $this->actingAs($administrator)->get(route('profile.show'))->assertRedirect(route('admin.settings').'#settings-profile');
        $this->get(route('profile.edit'))->assertRedirect(route('admin.settings').'#settings-profile');
        $html = $this->get(route('admin.settings'))->assertOk()
            ->assertSee('id="settings-profile"', false)->assertSee('Amelia Santos')->assertSee('amelia.admin@example.test')
            ->assertSee('System Administrator. Member since')
            ->assertSee(route('admin.settings.profile.update'))->getContent();
        $this->assertLessThan(strpos($html, 'id="settings-appearance"'), strpos($html, 'id="settings-profile"'));

        // Name alone needs no password.
        $this->from(route('admin.settings'))->patch(route('admin.settings.profile.update'), ['name' => '  Amelia R. Santos ', 'email' => 'amelia.admin@example.test'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.settings').'#settings-profile')->assertSessionHas('profile_status', 'Profile saved.');
        $this->assertSame('Amelia R. Santos', $administrator->refresh()->name);

        // A new email needs the current password, and cannot belong to another account.
        $this->from(route('admin.settings'))->patch(route('admin.settings.profile.update'), ['name' => 'Amelia R. Santos', 'email' => 'new.admin@example.test'])
            ->assertSessionHasErrorsIn('updateProfile', 'current_password');
        $this->from(route('admin.settings'))->patch(route('admin.settings.profile.update'), ['name' => 'Amelia R. Santos', 'email' => 'new.admin@example.test', 'current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('updateProfile', 'current_password');
        $this->from(route('admin.settings'))->patch(route('admin.settings.profile.update'), ['name' => 'Amelia R. Santos', 'email' => 'taken@example.test', 'current_password' => 'password'])
            ->assertSessionHasErrorsIn('updateProfile', 'email');
        $this->assertSame('amelia.admin@example.test', $administrator->refresh()->email);

        $this->from(route('admin.settings'))->patch(route('admin.settings.profile.update'), ['name' => 'Amelia R. Santos', 'email' => 'New.Admin@Example.test', 'current_password' => 'password'])
            ->assertSessionHasNoErrors()->assertSessionHas('profile_status', 'Profile saved.');
        $this->assertSame('new.admin@example.test', $administrator->refresh()->email);

        $audits = AuditLog::query()->where('action', 'admin_profile_updated')->orderBy('id')->pluck('description')->all();
        $this->assertSame(['Administrator changed their own name.', 'Administrator changed their own email address.'], $audits);

        // Saving without changes says so and records nothing.
        $this->patch(route('admin.settings.profile.update'), ['name' => 'Amelia R. Santos', 'email' => 'new.admin@example.test'])
            ->assertSessionHas('profile_status', 'No changes to save.');
        $this->assertSame(2, AuditLog::query()->where('action', 'admin_profile_updated')->count());
    }
}
