<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Message;
use App\Models\Referral;
use App\Models\Session;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** compass:remove-demo-case removes BraveHarbor12's demo emergency case (Helper Rina Alonzo, coordinator Elena Cruz) and keeps the account. */
class RemoveDemoCaseTest extends TestCase
{
    use RefreshDatabase;

    private Session $case;

    private EmergencyAlert $alert;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['database.connections.identity_vault' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'identity_vault.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        DB::purge('identity_vault');
        $this->artisan('migrate', ['--database' => 'identity_vault', '--path' => 'database/migrations/identity_vault', '--force' => true])->assertSuccessful();
        $this->seed(DatabaseSeeder::class);

        $seeker = HelpSeeker::where('generated_alias', 'BraveHarbor12')->firstOrFail();
        $this->case = Session::where('seeker_id', $seeker->id)->where('risk_level', 'emergency')->firstOrFail();
        $elena = Adviser::where('first_name', 'Elena')->where('last_name', 'Cruz')->firstOrFail();
        // The live case also has an open emergency coordinated by Elena Cruz.
        $this->alert = EmergencyAlert::create(['session_id' => $this->case->id, 'seeker_id' => $seeker->id, 'adviser_id' => $elena->id,
            'trigger_reason' => 'Demo emergency', 'status' => 'notified', 'referral_id' => Referral::where('session_id', $this->case->id)->value('id')]);
        DB::table('emergency_review_actions')->insert(['emergency_alert_id' => $this->alert->id, 'actor_id' => $elena->user_account_id,
            'action' => 'acknowledged', 'notes' => 'Acknowledged.', 'created_at' => now()]);
    }

    public function test_the_preview_changes_nothing(): void
    {
        $sessions = Session::count();

        $this->artisan('compass:remove-demo-case')
            ->expectsOutputToContain('Preview (dry run, nothing is written)')
            ->expectsOutputToContain('Run again with --apply')
            ->assertSuccessful();

        $this->assertSame($sessions, Session::count());
        $this->assertDatabaseHas('emergency_alerts', ['id' => $this->alert->id]);
    }

    public function test_apply_removes_the_case_keeps_the_account_and_frees_the_helper(): void
    {
        $seeker = $this->case->seeker;
        $otherSessions = Session::where('seeker_id', $seeker->id)->whereKeyNot($this->case->id)->pluck('id');
        $referralIds = Referral::where('session_id', $this->case->id)->pluck('id');
        $this->assertNotEmpty($referralIds, 'The seeded demo referral exists.');
        $this->assertGreaterThan(0, Message::where('session_id', $this->case->id)->count());
        $rina = Helper::where('first_name', 'Rina')->where('last_name', 'Alonzo')->firstOrFail();
        $this->assertSame($rina->id, $this->case->helper_id);
        $untouched = Session::where('seeker_id', '!=', $seeker->id)->count();

        $this->artisan('compass:remove-demo-case', ['--apply' => true])->expectsOutputToContain('Removed')->assertSuccessful();

        $this->assertDatabaseMissing('counseling_sessions', ['id' => $this->case->id]);
        $this->assertSame(0, Message::where('session_id', $this->case->id)->count());
        $this->assertDatabaseMissing('emergency_alerts', ['id' => $this->alert->id]);
        $this->assertDatabaseMissing('emergency_review_actions', ['emergency_alert_id' => $this->alert->id]);
        $this->assertSame(0, Referral::whereIn('id', $referralIds)->count());
        $this->assertDatabaseHas('help_seekers', ['id' => $seeker->id, 'generated_alias' => 'BraveHarbor12']);
        $this->assertSame($otherSessions->count(), Session::whereIn('id', $otherSessions)->count(), 'Other BraveHarbor12 sessions stay.');
        $this->assertSame($untouched, Session::where('seeker_id', '!=', $seeker->id)->count(), "Other Seekers' sessions stay.");
        $this->assertFalse($rina->fresh()->assignmentBlockers()->exists(), 'Rina Alonzo is no longer held by the case.');
        $this->assertNotSame('busy', $rina->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'demo_case_removed', 'target_id' => $seeker->id]);

        $this->artisan('compass:remove-demo-case', ['--apply' => true])->expectsOutputToContain('Nothing to remove')->assertSuccessful();
    }
}
