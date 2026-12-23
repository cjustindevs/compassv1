<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsentRecord;
use App\Models\Helper;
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
        $this->assertSame(28, DB::connection('identity_vault')->table('idv_identities')->count(), 'From the main history, Paolo\'s team and the report history (fixed random seeds).');

        // A pre-existing inactive account that only shares an email is never switched on.
        $outsider = User::where('email', 'seeker1@compass.edu.ph')->first();
        app(ShowcaseData::class)->remove();
        $outsider->forceFill(['is_active' => false])->save();
        app(ShowcaseData::class)->import();
        $this->assertFalse((bool) $outsider->fresh()->is_active);
    }

    public function test_practice_records_add_attendance_pairings_fuller_notes_and_closed_reviews_once(): void
    {
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();
        $data = app(ShowcaseData::class);
        $batch = $data->practiceExisting();
        $this->assertNotNull($batch);
        $ids = $batch->metadata['record_ids'];

        // Attendance for past duties: mostly on time, some Late, a few Absent; older ones verified by a Moderator.
        $attendance = \App\Models\HelperAttendance::whereIn('id', $ids['helper_attendance']);
        $this->assertGreaterThan(30, (clone $attendance)->count());
        $this->assertGreaterThan(0, (clone $attendance)->where('minutes_late', '>', \App\Models\HelperAttendance::LATE_AFTER_MINUTES)->count());
        $this->assertGreaterThan((clone $attendance)->count() / 2, (clone $attendance)->where('absent', false)->where('minutes_late', '<=', \App\Models\HelperAttendance::LATE_AFTER_MINUTES)->count());
        $this->assertGreaterThan(0, (clone $attendance)->whereNotNull('verified_at')->count());
        $this->assertSame(0, (clone $attendance)->whereNotNull('verified_by')->whereHas('verifier', fn ($q) => $q->where('role', '!=', 'moderator'))->count(), 'Only Moderators verify.');
        $this->assertSame(0, (clone $attendance)->where('absent', false)->where(fn ($q) => $q->whereNull('time_in')->orWhereNull('time_out'))->count(), 'Every attended duty is closed.');

        // Every active verified Helper is paired, at most 10 per Moderator, each with a private note.
        $pairings = \App\Models\ModeratorPairing::current()->get();
        $this->assertGreaterThan(5, $pairings->count());
        $this->assertLessThanOrEqual(\App\Models\ModeratorPairing::MAX_HELPERS, $pairings->countBy('moderator_id')->max());
        $this->assertSame(count($ids['moderator_pairings']), count($ids['moderator_guidance_notes']));
        $this->assertStringNotContainsString('Strong listener', (string) DB::table('moderator_guidance_notes')->value('body'), 'Notes are stored encrypted.');

        // Observations and reflections meet the documentation limits; most evaluated sessions have a closed review.
        $reports = \App\Models\SessionReport::whereIn('session_id', $data->existing()->metadata['record_ids']['counseling_sessions'])->get();
        $this->assertSame(0, $reports->filter(fn ($r) => mb_strlen((string) $r->observations) < 50 || mb_strlen((string) $r->personal_reflection) < 100)->count());
        $closed = $reports->whereNotNull('review_closed_at');
        $this->assertGreaterThan(10, $closed->count());
        $this->assertSame(0, $closed->filter(fn ($r) => ! isset(\App\Models\SessionReport::REVIEW_RESULTS[$r->review_result]) || mb_strlen((string) $r->review_closing_comment) < 20)->count());
        $this->assertSame(0, $closed->filter(fn ($r) => ! $r->adviser_reviewed)->count(), 'Only evaluated sessions are closed.');

        // Applying again adds nothing; removing takes the practice records out with the rest.
        $before = \App\Models\HelperAttendance::count();
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();
        $this->assertSame($before, \App\Models\HelperAttendance::count());
        $this->artisan('compass:showcase', ['action' => 'remove'])->assertSuccessful();
        $this->assertNull($data->practiceExisting());
        $this->assertSame(0, \App\Models\HelperAttendance::whereIn('id', $ids['helper_attendance'])->count());
        $this->assertSame(0, \App\Models\ModeratorPairing::whereIn('id', $ids['moderator_pairings'])->count());
    }

    public function test_paolo_supervises_helpers_with_a_finished_history_once(): void
    {
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();

        $paolo = User::where('email', 'paolo@compass.local')->first();
        $team = Helper::where('adviser_id', $paolo->adviser->id)->get();
        $this->assertCount(count(ShowcaseData::TEAM), $team);
        $this->assertTrue(Hash::check('Helper@123', User::where('email', 'lea@compass.local')->value('password')));
        // The team's own history; the report history may also give these Helpers a few referral sessions.
        $teamIds = app(ShowcaseData::class)->teamExisting()->metadata['record_ids']['counseling_sessions'];
        $sessions = Session::whereIn('id', $teamIds);
        $this->assertSame(ShowcaseData::TEAM_SESSIONS, (clone $sessions)->count());
        $this->assertSame(0, (clone $sessions)->whereNotIn('session_status', ['completed', 'evaluated'])->count(), 'Nothing is left open.');
        $this->assertSame(ShowcaseData::TEAM_SESSIONS, (clone $sessions)->where('review_adviser_id', $paolo->adviser->id)->count());
        $this->assertGreaterThan(5, HelperCompetencyHistory::whereIn('helper_id', $team->pluck('id'))->count());
        $this->assertGreaterThan(5, (clone $sessions)->where('start_time', '>=', now()->subDays(30))->count(), 'Recent sessions fill the default monthly view.');

        $response = $this->actingAs($paolo)->get('/performance-analytics');
        $response->assertOk();
        $response->assertDontSee('No sessions were recorded for these filters');

        $first = app(ShowcaseData::class)->teamExisting()->id;
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();
        $this->assertSame($first, app(ShowcaseData::class)->teamExisting()->id, 'Applying twice adds nothing.');
        $this->assertSame(ShowcaseData::TEAM_SESSIONS, Session::whereIn('id', $teamIds)->count());

        $this->artisan('compass:showcase', ['action' => 'remove'])->assertSuccessful();
        $this->assertSame(0, Session::whereIn('helper_id', $team->pluck('id'))->count());
        $this->assertFalse((bool) User::where('email', 'lea@compass.local')->value('is_active'));
        $this->assertNull(app(ShowcaseData::class)->teamExisting());

        // Loading again switches the same Helpers back on under Paolo.
        $this->assertTrue(app(ShowcaseData::class)->import()['team']['created']);
        $this->assertTrue((bool) User::where('email', 'lea@compass.local')->value('is_active'));
        $this->assertSame(count(ShowcaseData::TEAM), Helper::where('adviser_id', $paolo->adviser->id)->count());
        $this->assertSame(ShowcaseData::TEAM_SESSIONS, Session::whereIn('id', app(ShowcaseData::class)->teamExisting()->metadata['record_ids']['counseling_sessions'])->count());
    }

    public function test_every_professional_and_each_adviser_without_helpers_gets_report_history_once(): void
    {
        $notifications = Notification::count();
        $this->artisan('compass:showcase', ['action' => 'apply'])->expectsOutputToContain('Report history added')->assertSuccessful();
        $batch = app(ShowcaseData::class)->reportsExisting();
        $this->assertNotNull($batch);
        $this->assertSame($notifications, Notification::count(), 'No notifications are sent.');

        foreach (\App\Models\PsychologyProfessional::whereHas('user', fn ($q) => $q->where('is_active', true))->with('user')->get() as $professional) {
            $added = Referral::whereIn('id', $batch->metadata['record_ids']['referrals'])->where('professional_id', $professional->id);
            $this->assertGreaterThanOrEqual(count(ShowcaseData::PROFESSIONAL_CASES), (clone $added)->count(), $professional->user->email);
            $this->assertSame(0, (clone $added)->where('completed_at', '>', now())->count(), 'Nothing is dated in the future.');
            $this->actingAs($professional->user)->get(route('professional.reports'))->assertOk()
                ->assertViewHas('analytics', fn ($data) => $data['received']['total'] >= 3 && $data['completed']['total'] >= 2 && $data['accepted'] >= 3)
                ->assertViewHas('records', fn ($records) => $records->total() >= 3);
        }

        foreach (ShowcaseData::REPORT_TEAMS as $email => $members) {
            $adviser = User::where('email', $email)->first()->adviser;
            $team = Helper::where('adviser_id', $adviser->id)->whereIn('email', array_column($members, 0))->get();
            $this->assertCount(count($members), $team, $email);
            $this->assertGreaterThanOrEqual(ShowcaseData::REPORT_TEAM_SESSIONS, Session::whereIn('helper_id', $team->pluck('id'))->count());
            $this->assertTrue(Hash::check('Helper@123', User::where('email', $members[0][0])->value('password')));
            $this->actingAs($adviser->user)->get(route('adviser.reports'))->assertOk()->assertDontSee('No records match these filters.');
        }

        $this->artisan('compass:showcase', ['action' => 'apply'])->expectsOutputToContain('Report history already present')->assertSuccessful();
        $this->assertSame($batch->id, app(ShowcaseData::class)->reportsExisting()->id, 'Applying twice adds nothing.');

        $ids = $batch->metadata['record_ids']['counseling_sessions'];
        $this->artisan('compass:showcase', ['action' => 'remove'])->assertSuccessful();
        $this->assertSame(0, Session::whereIn('id', $ids)->count());
        $this->assertFalse((bool) User::where('email', 'nico@compass.local')->value('is_active'));
        $this->assertNull(app(ShowcaseData::class)->reportsExisting());
    }

    public function test_a_deployment_that_already_has_the_history_gets_paolos_team_on_the_next_apply(): void
    {
        // Paolo already supervises an active Helper, so the first load leaves his team out (as on a deployment loaded before the team existed).
        $this->artisan('compass:showcase', ['action' => 'apply'])->assertSuccessful();
        app(ShowcaseData::class)->remove();
        $paolo = User::where('email', 'paolo@compass.local')->first();
        $paolo->forceFill(['is_active' => true])->save();
        $gab = User::where('email', 'gab@compass.local')->first()->helper;
        $home = $gab->adviser_id;
        $gab->adviser_id = $paolo->adviser->id;
        $gab->save();
        $this->assertFalse(app(ShowcaseData::class)->import()['team']['created']);
        $this->assertNotNull(app(ShowcaseData::class)->existing());

        $gab->adviser_id = $home;
        $gab->save();
        $this->artisan('compass:showcase', ['action' => 'apply'])->expectsOutputToContain('already present')->assertSuccessful();
        $this->assertNotNull(app(ShowcaseData::class)->teamExisting());
        $this->assertSame(count(ShowcaseData::TEAM), Helper::where('adviser_id', $paolo->adviser->id)->whereHas('user', fn ($q) => $q->where('is_active', true))->count());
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
