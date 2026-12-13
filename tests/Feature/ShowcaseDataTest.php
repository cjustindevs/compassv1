<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsentRecord;
use App\Models\HelperCompetencyHistory;
use App\Models\HelpSeekerEvaluation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Services\ShowcaseData;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ShowcaseDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_it_adds_a_realistic_history_once_and_removes_it_again(): void
    {
        $notifications = Notification::count();
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();

        $batch = app(ShowcaseData::class)->existing();
        $ids = $batch->metadata['record_ids']['counseling_sessions'];
        $sessions = Session::whereIn('id', $ids);
        $this->assertSame(ShowcaseData::SESSIONS + ShowcaseData::CANCELLED, (clone $sessions)->count());
        $this->assertSame(0, Session::whereIn('id', $ids)->whereIn('session_status', ['active', 'waiting', 'helper_assigned', 'pending_review'])->count(), 'Nothing is left open.');
        $this->assertGreaterThan(15, (clone $sessions)->where('session_type', 'voice')->count());
        $this->assertGreaterThan(600, Message::whereIn('session_id', $ids)->count());
        $this->assertGreaterThan(70, HelpSeekerEvaluation::whereIn('session_id', $ids)->count());
        $this->assertGreaterThan(40, HelperCompetencyHistory::count());
        $this->assertGreaterThan(3, Referral::whereIn('session_id', $ids)->count());
        $this->assertSame(0, Message::whereIn('session_id', $ids)->where('message_text', 'like', '%[DEMO%')->count(), 'No visible demo labels.');
        $this->assertSame($notifications, Notification::count(), 'No notifications are sent.');
        $this->assertGreaterThan(3, DB::connection('identity_vault')->table('idv_identities')->count());
        $this->assertGreaterThan(3, DB::connection('identity_vault')->table('idv_release_records')->count());
        $this->assertStringNotContainsString('@compass.local', (string) DB::connection('identity_vault')->table('idv_identities')->value('email'), 'Vault fields are encrypted.');

        // Every role has the accounts asked for: 15+ Seekers, 5 of each staff role, and the Admins.
        $roles = User::where('is_active', true)->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        $this->assertGreaterThanOrEqual(15, $roles['seeker']);
        foreach (['helper', 'adviser', 'moderator', 'professional'] as $role) {
            $this->assertGreaterThanOrEqual(5, $roles[$role], $role);
        }

        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();
        $this->assertSame(ShowcaseData::SESSIONS + ShowcaseData::CANCELLED, Session::whereIn('id', $ids)->count(), 'Applying twice adds nothing.');

        $this->artisan('compass:showcase', ['action' => 'remove'])->assertSuccessful();
        $this->assertSame(0, Session::whereIn('id', $ids)->count());
        $this->assertSame(0, DB::connection('identity_vault')->table('idv_identities')->count());
        $this->assertFalse(User::where('email', 'bea.santos@compass.local')->value('is_active'));
        $this->assertNull(app(ShowcaseData::class)->existing());
        $this->assertTrue(AuditLog::where('action', 'showcase_data_removed')->exists());

        // Loading it again switches its own accounts back on with their listed passwords.
        $this->assertTrue(app(ShowcaseData::class)->import()['created']);
        $bea = User::where('email', 'bea.santos@compass.local')->first();
        $this->assertTrue((bool) $bea->is_active);
        $this->assertTrue(Hash::check('Seeker@123', $bea->password));
        $this->assertSame(1, ConsentRecord::where('seeker_id', $bea->helpSeeker->id)->where('document_type', 'privacy_policy')->count());
        $this->assertTrue((bool) User::where('email', 'paolo@compass.local')->value('is_active'));
        $this->assertSame(16, DB::connection('identity_vault')->table('idv_identities')->count());

        // A pre-existing inactive account that only shares an email is never switched on.
        $outsider = User::where('email', 'seeker1@compass.edu.ph')->first();
        app(ShowcaseData::class)->remove();
        $outsider->forceFill(['is_active' => false])->save();
        app(ShowcaseData::class)->import();
        $this->assertFalse((bool) $outsider->fresh()->is_active);
    }

    public function test_every_page_without_parameters_loads_for_each_role_with_the_history(): void
    {
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();
        $users = [
            'seeker' => User::where('email', 'bea.santos@compass.local')->first(),
            'helper' => $helper = User::where('email', 'elsa@compass.local')->first(),
            'adviser' => $helper->helper->adviser->user,
            'moderator' => User::where('email', 'bianca@compass.local')->first(),
            'professional' => User::where('email', 'angelica@compass.local')->first(),
            'admin' => User::where('email', 'admin@example.com')->first(),
        ];
        $failures = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $role = explode('/', $uri)[0];
            if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || ! isset($users[$role])
                || preg_match('/export|download|logout|print|csv|pdf|backup/i', $uri)) {
                continue;
            }
            $status = $this->actingAs($users[$role])->get('/'.$uri)->getStatusCode();
            if ($status >= 500) {
                $failures[] = $uri.' => '.$status;
            }
        }
        $this->assertSame([], $failures);

        foreach (['/helper/dashboard' => 'helper', '/adviser/dashboard' => 'adviser', '/seeker/dashboard' => 'seeker'] as $page => $role) {
            $response = $this->actingAs($users[$role])->get($page);
            $this->assertSame(200, $response->getStatusCode(), $page.' redirected to '.$response->headers->get('Location'));
        }
    }
}
