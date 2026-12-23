<?php

namespace Tests\Feature\Admin;

use App\Models\HelpSeeker;
use App\Models\User;
use App\Services\DataRetention;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Admin > Data Retention: rules, preview, secure removal, status and audit. */
class DataRetentionTest extends TestCase
{
    use RefreshDatabase;

    private Encrypter $cipher;

    protected function setUp(): void
    {
        parent::setUp();
        $key = str_repeat('r', 32);
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:'.base64_encode($key), 'session.driver' => 'database']);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
        $this->cipher = new Encrypter($key, 'AES-256-CBC');
    }

    protected function tearDown(): void
    {
        DB::purge('identity_vault');
        parent::tearDown();
    }

    /** Two of everything: one past its keeping period, one not. */
    private function seedData(): void
    {
        foreach (['Old-Seeker' => now()->subHour(), 'New-Seeker' => now()->addDays(3)] as $alias => $expires) {
            $seeker = HelpSeeker::create(['user_account_id' => User::factory()->create(['role' => 'seeker'])->id, 'generated_alias' => $alias, 'pseudo_id' => 'PS-'.$alias]);
            DB::table('seeker_request_drafts')->insert(['seeker_id' => $seeker->id, 'instrument_version' => 'v1', 'stage' => 'screening',
                'payload' => encrypt(['answer' => 'private draft '.$alias]), 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
        }
        // The test runs inside a transaction that is rolled back, so the made-up call is never checked.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table('voice_signals')->insert([
            ['call_id' => '00000000-0000-0000-0000-000000000001', 'recipient_id' => 1, 'payload' => 'offer-old', 'expires_at' => now()->subMinute()],
            ['call_id' => '00000000-0000-0000-0000-000000000001', 'recipient_id' => 1, 'payload' => 'offer-new', 'expires_at' => now()->addMinute()],
        ]);
        DB::table('sessions')->insert([
            ['id' => 'old-session', 'user_id' => null, 'ip_address' => '203.0.113.5', 'user_agent' => 'Old Browser', 'payload' => 'secret-old', 'last_activity' => now()->subDays(31)->getTimestamp()],
            // Timed out, but kept for 30 days.
            ['id' => 'expired-session', 'user_id' => null, 'ip_address' => '203.0.113.7', 'user_agent' => 'Expired Browser', 'payload' => 'secret-expired', 'last_activity' => now()->subDays(3)->getTimestamp()],
            ['id' => 'live-session', 'user_id' => null, 'ip_address' => '203.0.113.6', 'user_agent' => 'Live Browser', 'payload' => 'secret-live', 'last_activity' => now()->getTimestamp()],
        ]);
        DB::table('password_reset_tokens')->insert([
            ['email' => 'old@example.test', 'token' => bcrypt('old'), 'created_at' => now()->subHours(3)],
            ['email' => 'new@example.test', 'token' => bcrypt('new'), 'created_at' => now()->subMinutes(5)],
        ]);
        foreach (['PS-EXPIRED' => now()->subDay(), 'PS-CURRENT' => now()->addDays(100)] as $pseudo => $expires) {
            DB::connection('identity_vault')->table('idv_identities')->insert(['pseudo_id' => $pseudo, 'seeker_alias' => 'Calm-Star',
                'real_name' => $this->cipher->encryptString('Maria Santos'), 'is_active' => true, 'data_expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_only_administrators_reach_data_retention(): void
    {
        foreach (['adviser', 'moderator', 'helper', 'professional', 'seeker'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.data-retention'))->assertRoleBlocked();
            $this->actingAs($user)->post(route('admin.data-retention.run'))->assertForbidden();
        }
        auth()->logout();
        $this->get(route('admin.data-retention'))->assertRedirect();
    }

    public function test_page_lists_each_rule_with_what_is_waiting_and_the_kept_data(): void
    {
        $this->seedData();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.data-retention'))->assertOk()
            ->assertSee('Data Retention')
            ->assertSeeInOrder(['Unsent request drafts', '30 days after they were last saved', 'Why this period', 'Every hour', 'Not run yet'])
            ->assertSee('Nothing is kept for less than 30 days')
            ->assertSee('Voice call connection messages')
            ->assertSeeInOrder(['Expired sign-ins', 'timed out after 2 hours', '30 days after the last activity', 'A month lets an Administrator'])
            ->assertSeeInOrder(['Password reset links', '1 hour after they are sent', 'Kept short for security'])
            ->assertSeeInOrder(['Voice call connection messages', '2 minutes', 'Kept short for security'])
            ->assertSeeInOrder(['Identity Vault records', '365 days, then the details are erased'])
            ->assertSee('Kept, not removed automatically')->assertSee('Kept permanently')
            // The preview names what a run would remove.
            ->assertSee('This will remove:')
            ->assertSee('1 unsent request draft')->assertSee('1 voice call connection message')->assertSee('1 expired sign-in')
            ->assertSee('1 password reset link')->assertSee('1 Identity Vault record')
            ->assertSee('Remove 5 records')
            ->assertDontSee('Maria Santos')->assertDontSee('secret-old');
    }

    public function test_run_now_blanks_then_removes_only_expired_records_and_is_audited(): void
    {
        $this->seedData();
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Retention Admin']);
        $blanked = [];
        DB::listen(function ($query) use (&$blanked) {
            if (str_starts_with(strtolower($query->sql), 'update') && ! str_contains($query->sql, 'data_retention_status')) {
                $blanked[] = $query->sql;
            }
        });

        $this->actingAs($admin)->post(route('admin.data-retention.run'))->assertRedirect(route('admin.data-retention'))
            ->assertSessionHas('retention_status', 'Removed 1 unsent request draft, 1 voice call connection message, 1 expired sign-in, 1 password reset link and 1 Identity Vault record. The run is recorded in the Audit Logs.');

        $this->assertSame(['New-Seeker'], DB::table('seeker_request_drafts')->join('help_seekers', 'help_seekers.id', '=', 'seeker_request_drafts.seeker_id')->pluck('generated_alias')->all());
        $this->assertSame(['offer-new'], DB::table('voice_signals')->pluck('payload')->all());
        // Requests in this test may add their own sign-in rows, so check the two seeded ones.
        $this->assertSame(['expired-session', 'live-session'], DB::table('sessions')->whereIn('id', ['old-session', 'expired-session', 'live-session'])->orderBy('id')->pluck('id')->all());
        $this->assertSame(['new@example.test'], DB::table('password_reset_tokens')->pluck('email')->all());
        $vault = DB::connection('identity_vault')->table('idv_identities');
        $this->assertNull((clone $vault)->where('pseudo_id', 'PS-EXPIRED')->value('real_name'));
        $this->assertNotNull((clone $vault)->where('pseudo_id', 'PS-CURRENT')->value('real_name'));

        // Sensitive fields were overwritten before each delete.
        foreach (['seeker_request_drafts', 'voice_signals', 'sessions', 'password_reset_tokens'] as $table) {
            $this->assertNotEmpty(array_filter($blanked, fn ($sql) => str_contains($sql, '"'.$table.'"')), "{$table} was not blanked first");
        }

        $this->assertDatabaseHas('audit_logs', ['user_account_id' => $admin->id, 'action' => 'data_retention_run', 'module' => 'data_retention',
            'description' => 'Ran data cleanup now: 1 unsent request draft, 1 voice call connection message, 1 expired sign-in, 1 password reset link, 1 Identity Vault record removed.']);
        $this->assertDatabaseHas('data_retention_status', ['rule' => 'seeker_drafts', 'last_removed' => 1, 'total_removed' => 1, 'last_trigger' => 'manual', 'last_user_id' => $admin->id]);

        $this->get(route('admin.data-retention'))->assertOk()
            ->assertSee('Removed 1 unsent request draft, run by Retention Admin')
            ->assertSee('Nothing is waiting right now')->assertSee('Run check');

        $this->post(route('admin.data-retention.run'))->assertSessionHas('retention_status', 'Nothing was due. The run is recorded in the Audit Logs.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_retention_run', 'description' => 'Ran data cleanup now: nothing was due.']);
        $this->assertDatabaseHas('data_retention_status', ['rule' => 'seeker_drafts', 'last_removed' => 0, 'total_removed' => 1]);
    }

    public function test_scheduled_runs_record_status_and_audit_only_meaningful_removals(): void
    {
        $this->seedData();

        $this->artisan('retention:run')->assertSuccessful();

        $this->assertDatabaseHas('data_retention_status', ['rule' => 'voice_signals', 'last_removed' => 1, 'last_trigger' => 'automatic', 'last_user_id' => null]);
        $this->assertDatabaseHas('audit_logs', ['user_account_id' => null, 'action' => 'data_retention_automatic', 'description' => 'Automatic cleanup removed 1 unsent request draft.']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_retention_automatic', 'description' => 'Automatic cleanup removed 1 Identity Vault record.']);
        // Voice connection messages expire every few minutes; they are not written to the Audit Logs.
        $this->assertDatabaseMissing('audit_logs', ['description' => 'Automatic cleanup removed 1 voice call connection message.']);

        // A second run with nothing due adds no audit entries.
        $before = DB::table('audit_logs')->count();
        $this->artisan('identity-vault:purge-expired')->assertSuccessful();
        app(DataRetention::class)->run('seeker_drafts');
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertDatabaseHas('data_retention_status', ['rule' => 'identity_vault', 'last_removed' => 0, 'total_removed' => 1]);
    }

    public function test_a_missing_vault_does_not_stop_the_other_rules(): void
    {
        $this->seedData();
        config(['identity_vault.key' => null]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.data-retention'))->assertOk()->assertSee('Vault not connected');
        $this->post(route('admin.data-retention.run'))
            ->assertSessionHas('retention_status', 'Removed 1 unsent request draft, 1 voice call connection message, 1 expired sign-in and 1 password reset link. The run is recorded in the Audit Logs.')
            ->assertSessionHas('retention_error', 'Could not run: Identity Vault records. Everything else ran. Check System Health, then try again.');
        $this->assertDatabaseHas('data_retention_status', ['rule' => 'identity_vault', 'last_failure' => 'not_connected']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_retention_run',
            'description' => 'Ran data cleanup now: 1 unsent request draft, 1 voice call connection message, 1 expired sign-in, 1 password reset link removed. Could not run: Identity Vault records.']);
    }

    public function test_no_keeping_period_can_be_set_below_30_days(): void
    {
        config(['identity_vault.retention_days' => 7, 'voice.recording.retention_days' => 1]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertSame(30, DataRetention::days('identity_vault.retention_days'));
        $this->assertSame(30, DataRetention::days('voice.recording.retention_days'));
        $this->assertSame(30, \App\Models\SeekerRequestDraft::RETENTION_DAYS);
        $this->actingAs($admin)->get(route('admin.data-retention'))->assertOk()
            ->assertSee('30 days, then the details are erased')->assertSee('30 days, then the audio is deleted')
            ->assertDontSee('7 days, then');
        // Every rule says why.
        foreach (app(DataRetention::class)->definitions() as $rule) {
            $this->assertNotSame('', $rule['why']);
        }
    }

    public function test_an_expired_sign_in_is_kept_but_cannot_be_used(): void
    {
        $user = User::factory()->create(['role' => 'seeker']);
        DB::table('sessions')->insert(['id' => 'api-'.\Illuminate\Support\Str::uuid(), 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'Phone',
            'payload' => '', 'last_activity' => now()->subMinutes(config('session.lifetime') + 10)->getTimestamp()]);

        // A new sign-in is allowed (the old one timed out) and the expired record stays for Data Retention.
        $this->assertTrue(app(\App\Services\LoginSessionService::class)->reserve($user, 'new-web-session'));
        $this->assertSame(2, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(0, app(DataRetention::class)->due('sign_in_sessions'));
    }

    public function test_vault_page_erase_updates_the_retention_status(): void
    {
        $this->seedData();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.identity-vault.purge'))->assertSessionHas('vault_status');

        $this->assertDatabaseHas('data_retention_status', ['rule' => 'identity_vault', 'last_removed' => 1, 'last_trigger' => 'manual']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity_vault_erased']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'data_retention_run']);
    }
}
