<?php

namespace Tests\Feature\Admin;

use App\Models\{Adviser, HelpSeeker, Helper, PsychologyProfessional, Referral, Session};
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Admin: Identity Vault management and restricted identity access. */
class IdentityVaultAdminTest extends TestCase
{
    use RefreshDatabase;

    private Encrypter $cipher;

    protected function setUp(): void
    {
        parent::setUp();
        $key = str_repeat('v', 32);
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:'.base64_encode($key)]);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
        $this->cipher = new Encrypter($key, 'AES-256-CBC');
    }

    protected function tearDown(): void
    {
        DB::purge('identity_vault');
        parent::tearDown();
    }

    private function record(string $pseudo, array $overrides = []): void
    {
        DB::connection('identity_vault')->table('idv_identities')->insert($overrides + [
            'pseudo_id' => $pseudo, 'seeker_alias' => 'Calm-Star',
            'real_name' => $this->cipher->encryptString('Maria Santos'), 'phone_number' => $this->cipher->encryptString('+639171234567'),
            'is_active' => true, 'data_expires_at' => now()->addDays(200), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(string $pseudo, string $action, string $status, ?int $userId = null, ?string $role = null): void
    {
        DB::connection('identity_vault')->table('idv_access_logs')->insert([
            'pseudo_id' => $pseudo, 'accessed_by_user_id' => $userId, 'accessed_by_role' => $role, 'action' => $action,
            'access_status' => $status, 'access_result' => $status, 'access_reason' => $this->cipher->encryptString('Secret reason text'),
            'accessed_by_ip' => $this->cipher->encryptString('203.0.113.9'), 'accessed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_only_administrators_can_manage_the_vault(): void
    {
        foreach (['adviser', 'moderator', 'helper', 'professional', 'seeker'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.identity-vault'))->assertRoleBlocked();
            $this->actingAs($user)->post(route('admin.identity-vault.verify'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.identity-vault.purge'))->assertForbidden();
        }
    }

    public function test_page_shows_counts_and_history_but_never_identity_details(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Vault Admin']);
        $professional = User::factory()->create(['role' => 'professional', 'name' => 'Dr. Reyes']);
        $this->record('PS-ONE', ['identity_released' => true]);
        $this->record('PS-TWO', ['data_expires_at' => now()->addDays(10)]);
        $this->record('PS-OLD', ['is_active' => false, 'real_name' => null, 'phone_number' => null]);
        $this->log('PS-ONE', 'attempted_read', 'attempted', $professional->id, 'professional');
        $this->log('PS-ONE', 'read', 'success', $professional->id, 'professional');
        $this->log('PS-TWO', 'read', 'denied', $admin->id, 'admin');

        $html = $this->actingAs($admin)->get(route('admin.identity-vault'))->assertOk()
            ->assertSee('Connected')->assertSee('Set (AES-256)')
            ->assertSee('Records stored')->assertSee('Released to a Professional')->assertSee('Erase within 30 days')->assertSee('Blocked attempts')
            ->assertSee('Dr. Reyes')->assertSee('Psychology Professional')->assertSee('Professional opened released details')->assertSee('PS-ONE')
            ->assertDontSee('Maria Santos')->assertDontSee('+639171234567')->assertDontSee('Secret reason text')->assertDontSee('203.0.113.9')
            ->getContent();
        $this->assertMatchesRegularExpression('/Records stored<\/h3><strong[^>]*>2</', $html);
        $this->assertStringNotContainsString('Attempted read', $html, 'Attempt rows are not listed twice.');

        $this->get(route('admin.identity-vault', ['show' => 'problems']))->assertOk()
            ->assertSee('Denied')->assertDontSee('Dr. Reyes');
    }

    public function test_seekers_appear_by_alias_and_history_is_paged(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $seekerUser = User::factory()->create(['role' => 'seeker', 'name' => 'Real Seeker Name']);
        HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'Quiet-River', 'pseudo_id' => 'PS-SEEK']);
        $this->log('PS-SEEK', 'store', 'success', $seekerUser->id, 'seeker');
        $this->log('unresolved', 'store', 'denied', $seekerUser->id, 'seeker');

        $this->actingAs($admin)->get(route('admin.identity-vault'))->assertOk()
            ->assertSee('Quiet-River')->assertSee('Seeker submitted details')->assertSee('No record ID')
            ->assertDontSee('Real Seeker Name');

        for ($i = 0; $i < 26; $i++) {
            $this->log('PS-MANY', 'read', 'success', $admin->id, 'admin');
        }
        $this->get(route('admin.identity-vault'))->assertOk()->assertDontSee('Quiet-River');
        $this->get(route('admin.identity-vault', ['page' => 2]))->assertOk()->assertSee('Quiet-River');
    }

    public function test_administrators_still_cannot_open_released_identity(): void
    {
        $seeker = HelpSeeker::create(['user_account_id' => User::factory()->create(['role' => 'seeker'])->id, 'generated_alias' => 'Calm-Star', 'pseudo_id' => 'PS-ADMIN-TRY']);
        $adviser = Adviser::create(['user_account_id' => User::factory()->create(['role' => 'adviser'])->id, 'first_name' => 'A', 'last_name' => 'D', 'email' => 'adv@example.com']);
        $helper = Helper::create(['user_account_id' => User::factory()->create(['role' => 'helper'])->id, 'first_name' => 'H', 'last_name' => 'P', 'email' => 'hp@example.com', 'adviser_id' => $adviser->id]);
        $professional = PsychologyProfessional::create(['user_account_id' => User::factory()->create(['role' => 'professional'])->id, 'first_name' => 'P', 'last_name' => 'R', 'email' => 'pr@example.com']);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_status' => 'active', 'session_type' => 'chat',
            'risk_level' => 'emergency', 'requires_immediate_action' => true, 'created_date' => now()]);
        $referral = Referral::create(['session_id' => $session->id, 'helper_id' => $helper->id, 'adviser_id' => $adviser->id, 'professional_id' => $professional->id,
            'status' => 'pending_professional', 'approved_at' => now(), 'help_seeker_consent' => true, 'consent_obtained_at' => now(),
            'identity_disclosed' => true, 'referral_reason' => 'Support', 'referral_date' => now(), 'priority_level' => 'moderate']);
        $this->record('PS-ADMIN-TRY', ['identity_released' => true]);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('identity.show', $referral))->assertForbidden()->assertDontSee('Maria Santos');
        $this->post(route('identity.emergency', $session), ['reason' => 'Trying to read the identity as an Administrator.'])->assertForbidden();
        $this->assertSame(2, DB::connection('identity_vault')->table('idv_access_logs')
            ->where('pseudo_id', 'PS-ADMIN-TRY')->where('accessed_by_role', 'admin')->where('access_status', 'denied')->count(), 'Both attempts are recorded as denied.');
        // The admin page only offers status, the storage check and the retention erase.
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'admin.identity-vault')) {
                $this->assertContains($route->getActionMethod(), ['index', 'verify', 'purge']);
            }
        }
    }

    public function test_storage_check_runs_and_is_recorded_in_both_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.identity-vault.verify'))
            ->assertRedirect(route('admin.identity-vault'))->assertSessionHas('vault_status');
        $this->assertSame(0, DB::connection('identity_vault')->table('idv_identities')->count(), 'The test value is removed again.');
        $this->assertTrue(DB::connection('identity_vault')->table('idv_access_logs')
            ->where('action', 'storage_self_test')->where('access_status', 'success')->where('accessed_by_user_id', (string) $admin->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity_vault_checked', 'module' => 'identity_vault', 'user_account_id' => $admin->id]);
        $this->get(route('admin.identity-vault'))->assertSee('Passed')->assertSee('Test value');
    }

    public function test_erasing_expired_records_wipes_fields_keeps_history_and_is_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->record('PS-EXPIRED', ['data_expires_at' => now()->subDay()]);
        $this->record('PS-CURRENT');
        $this->log('PS-EXPIRED', 'read', 'success', 5, 'professional');

        $this->actingAs($admin)->post(route('admin.identity-vault.purge'))
            ->assertSessionHas('vault_status', 'Erased 1 expired record. The access history keeps who and when, without the details.');
        $vault = DB::connection('identity_vault');
        $expired = $vault->table('idv_identities')->where('pseudo_id', 'PS-EXPIRED')->first();
        $this->assertNull($expired->real_name);
        $this->assertNull($expired->phone_number);
        $this->assertSame(0, (int) $expired->is_active);
        $this->assertNotNull($vault->table('idv_identities')->where('pseudo_id', 'PS-CURRENT')->value('real_name'));
        $kept = $vault->table('idv_access_logs')->where('pseudo_id', 'PS-EXPIRED')->where('action', 'read')->first();
        $this->assertNotNull($kept);
        $this->assertNull($kept->access_reason);
        $this->assertNull($kept->accessed_by_ip);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity_vault_erased', 'description' => 'Erased 1 expired Identity Vault record.']);

        $this->post(route('admin.identity-vault.purge'))->assertSessionHas('vault_status', 'No records had passed their retention date.');
    }

    public function test_a_missing_vault_is_explained_instead_of_failing(): void
    {
        config(['identity_vault.key' => null]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.identity-vault'))->assertOk()
            ->assertSee('Not connected')->assertSee('Missing')->assertSee('IDENTITY_VAULT_ENCRYPTION_KEY')
            ->assertDontSee('Run storage check')->assertDontSee('Access history');
        $this->post(route('admin.identity-vault.purge'))->assertSessionHas('vault_error');
        $this->post(route('admin.identity-vault.verify'))->assertSessionHas('vault_error');
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity_vault_checked', 'description' => 'Identity Vault storage check failed.']);
    }
}
