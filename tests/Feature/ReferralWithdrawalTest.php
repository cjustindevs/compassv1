<?php

namespace Tests\Feature;

use App\Events\SessionEnded;
use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Services\IdentityVaultService;
use App\Services\ReferralWithdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A Seeker withdrawing a referral: "Withdrawn by Seeker" at once, or a safety review first for an
 * emergency referral. History keeps only the referral ID, referral date, withdrawal date and status.
 */
class ReferralWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Synthetic recommendation reason that must stay hidden.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([SessionEnded::class]);
    }

    private function fixture(string $priority = 'low'): array
    {
        $au = User::factory()->create(['role' => 'adviser']);
        $a = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ada', 'last_name' => 'Cruz', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $h = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $a->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $hu->email, 'status' => 'busy']);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'QuietOwl'.$su->id, 'pseudo_id' => 'PS-RW-'.$su->id]);
        $pu = User::factory()->create(['role' => 'professional']);
        $p = PsychologyProfessional::create(['user_account_id' => $pu->id, 'first_name' => 'Assigned', 'last_name' => 'Professional', 'email' => $pu->email, 'is_available' => true]);
        $mu = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        Moderator::create(['user_account_id' => $mu->id, 'first_name' => 'Mo', 'last_name' => 'Derator', 'email' => $mu->email]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $h->id, 'session_status' => 'completed', 'session_type' => 'chat',
            'start_time' => now()->subDay(), 'end_time' => now()->subDay()->addMinutes(40), 'helper_accepted_at' => now()->subDay(), 'created_date' => now()->subDay()]);
        $r = Referral::create(['session_id' => $session->id, 'helper_id' => $h->id, 'adviser_id' => $a->id, 'professional_id' => $p->id, 'status' => 'in_progress',
            'approved_at' => now(), 'help_seeker_consent' => true, 'consent_obtained_at' => now(), 'priority_level' => $priority,
            'referral_reason' => self::REASON, 'referral_date' => now()->subDays(3)]);

        return compact('au', 'hu', 'su', 'pu', 'mu', 'p', 'r', 'session', 'seeker');
    }

    private function withdraw(array $f)
    {
        return $this->actingAs($f['su'])->post(route('seeker.privacy.decision'), ['purpose' => 'referral', 'decision' => 'withdrawn', 'referral_id' => $f['r']->id]);
    }

    public function test_a_non_emergency_withdrawal_is_withdrawn_by_seeker_at_once_and_everyone_is_told(): void
    {
        $f = $this->fixture();

        $this->withdraw($f)->assertRedirect(route('seeker.referrals'))->assertSessionHas('success');

        $r = $f['r']->fresh();
        $this->assertSame(Referral::STATUS_WITHDRAWN, $r->status);
        $this->assertNotNull($r->withdrawn_at);
        $this->assertNotNull($r->closed_date);
        $this->assertFalse((bool) $r->help_seeker_consent);
        $this->assertSame('Withdrawn by Seeker', Referral::statusLabel($r->status));
        $this->assertTrue(Notification::where('user_account_id', $f['su']->id)->where('title', 'Referral withdrawn')->exists());
        $this->assertTrue(Notification::where('user_account_id', $f['pu']->id)->where('title', 'Referral withdrawn by Seeker')->exists());
        $this->assertTrue(Notification::where('user_account_id', $f['au']->id)->where('title', 'Referral withdrawn by Seeker')->exists());
        $this->assertFalse(Notification::where('user_account_id', $f['mu']->id)->exists(), 'Moderators are only called for emergency referrals.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'referral_withdrawn']);
    }

    public function test_history_shows_only_the_id_dates_and_status_to_every_role(): void
    {
        $f = $this->fixture();
        $this->withdraw($f);
        $r = $f['r']->fresh();
        $alias = $f['seeker']->generated_alias;

        // Professional: gone from the active list, listed under Withdrawn by Seeker, minimal record page.
        $this->actingAs($f['pu'])->get(route('professional.referrals'))->assertOk()
            ->assertSee('Withdrawn by Seeker')->assertDontSee($alias)->assertDontSee(self::REASON);
        $this->get(route('professional.withdrawals.show', $r->id))->assertOk()
            ->assertSee('Referral ID')->assertSee('Withdrawal date')->assertSee('Withdrawn by Seeker')
            ->assertDontSee($alias)->assertDontSee(self::REASON)->assertDontSee('Record safety assessment');
        $this->get(route('professional.referral.show', $r->id))->assertNotFound();

        // Adviser: a Withdrawn referrals card and a minimal record instead of the referral detail.
        $this->actingAs($f['au'])->get(route('adviser.referrals'))->assertOk()
            ->assertSee('Withdrawn referrals')->assertSee('#'.$r->id)->assertDontSee($alias);
        $this->get(route('adviser.referral.show', $r->case_reference))->assertOk()
            ->assertSee('Withdrawn by Seeker')->assertSee('Referral date')->assertDontSee($alias)->assertDontSee(self::REASON);

        // Moderator: the history table.
        $this->actingAs($f['mu'])->get(route('moderator.referral-withdrawals'))->assertOk()
            ->assertSee('No safety reviews waiting')->assertSee('#'.$r->id)->assertDontSee($alias);

        // Helper: the referral status page shows only the record.
        $this->actingAs($f['hu'])->get(route('helper.referral.status', $r->id))->assertOk()
            ->assertSee('Withdrawn by Seeker')->assertDontSee(self::REASON);

        // Seeker: listed under Past referrals with the four facts, not the recommendation.
        $this->actingAs($f['su'])->get(route('seeker.referrals'))->assertOk()
            ->assertSee('Past referrals')->assertSee('Withdrawn by Seeker')->assertDontSee(self::REASON);
    }

    public function test_an_emergency_withdrawal_waits_for_a_safety_review_and_alerts_the_professional_and_moderators(): void
    {
        $f = $this->fixture('emergency');

        $this->withdraw($f)->assertRedirect(route('seeker.referrals'))
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'check on your safety'));

        $r = $f['r']->fresh();
        $this->assertSame(Referral::STATUS_WITHDRAWAL_REVIEW, $r->status);
        $this->assertNull($r->closed_date);
        $this->assertNotNull($r->withdrawn_at);
        foreach ([$f['pu'], $f['mu']] as $user) {
            $this->assertTrue(Notification::where('user_account_id', $user->id)->where('title', 'Urgent: safety review for a withdrawn referral')->exists());
        }
        $this->assertTrue(Notification::where('user_account_id', $f['au']->id)->where('title', 'Emergency referral withdrawn: safety review')->exists());
        $this->assertTrue(Notification::where('user_account_id', $f['su']->id)->where('title', 'Withdrawal received: safety check first')->exists());

        $this->actingAs($f['su'])->get(route('seeker.referrals'))->assertOk()
            ->assertSee('A safety check comes first')->assertSee('tel:1553', false)->assertDontSee(self::REASON);
        $this->actingAs($f['pu'])->get(route('professional.referrals'))->assertOk()->assertSee('Safety review needed: referral #'.$r->id);
        $this->get(route('professional.withdrawals.show', $r->id))->assertOk()
            ->assertSee('Record safety assessment')->assertSee($f['seeker']->generated_alias);
        $this->actingAs($f['mu'])->get(route('moderator.referral-withdrawals'))->assertOk()
            ->assertSee('Referral #'.$r->id)->assertSee('Record safety assessment');
        // The Adviser sees only the record, not the review form.
        $this->actingAs($f['au'])->get(route('adviser.referral.show', $r->case_reference))->assertOk()
            ->assertSee('Withdrawal requested – safety review')->assertDontSee('Record safety assessment');
    }

    public function test_the_first_safety_review_wins_and_closes_the_referral(): void
    {
        $f = $this->fixture('emergency');
        $this->withdraw($f);
        $r = $f['r']->fresh();

        $this->actingAs($f['mu'])->post(route('moderator.referral-withdrawals.review', $r->id), ['outcome' => 'no_immediate_risk', 'notes' => 'short'])
            ->assertSessionHasErrors('notes');
        $this->post(route('moderator.referral-withdrawals.review', $r->id), [
            'outcome' => ReferralWithdrawal::OUTCOME_NO_RISK, 'notes' => 'Called the Seeker; they are safe and with family tonight.',
        ])->assertRedirect(route('moderator.referral-withdrawals'))->assertSessionHas('success');

        $r->refresh();
        $this->assertSame(Referral::STATUS_WITHDRAWN, $r->status);
        $this->assertSame(ReferralWithdrawal::OUTCOME_NO_RISK, $r->withdrawal_review_outcome);
        $this->assertSame($f['mu']->id, $r->withdrawal_reviewed_by);
        $this->assertNotNull($r->closed_date);
        $this->assertNotSame('Called the Seeker; they are safe and with family tonight.', DB::table('referrals')->where('id', $r->id)->value('withdrawal_review_notes'), 'Notes are stored encrypted.');
        $this->assertSame(0, EmergencyAlert::count());
        $this->assertTrue(Notification::where('user_account_id', $f['pu']->id)->where('message', 'like', '%safety review%recorded%')->exists());

        // The Professional is too late: told it was already recorded, nothing changes.
        $this->actingAs($f['pu'])->post(route('professional.withdrawals.review', $r->id), [
            'outcome' => ReferralWithdrawal::OUTCOME_CONCERN, 'notes' => 'Trying to record a second review after the first.',
        ])->assertRedirect(route('professional.withdrawals.show', $r->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'already recorded'));
        $this->assertSame(ReferralWithdrawal::OUTCOME_NO_RISK, $r->fresh()->withdrawal_review_outcome);
        $this->get(route('professional.withdrawals.show', $r->id))->assertOk()->assertSee('Safety review completed on');
    }

    public function test_a_safety_concern_opens_an_emergency_case_before_the_referral_closes(): void
    {
        Event::fake();
        $f = $this->fixture('emergency');
        $this->withdraw($f);
        $r = $f['r']->fresh();

        $this->actingAs($f['pu'])->post(route('professional.withdrawals.review', $r->id), [
            'outcome' => ReferralWithdrawal::OUTCOME_CONCERN, 'notes' => 'Seeker mentioned a plan to self-harm during the call.',
        ])->assertRedirect(route('professional.withdrawals.show', $r->id))->assertSessionHas('success');

        $this->assertSame(Referral::STATUS_WITHDRAWN, $r->fresh()->status);
        $alert = EmergencyAlert::where('session_id', $f['session']->id)->latest('id')->first();
        $this->assertNotNull($alert, 'An emergency case was opened.');
        $this->assertSame('withdrawal_safety_review', $alert->rule_code);
        $this->assertSame($r->id, $alert->referral_id);
        $this->assertFalse((bool) $alert->professional_referred, 'Consent was withdrawn, so the alert is not sent as a referral.');
    }

    public function test_only_the_assigned_professional_or_a_moderator_can_review(): void
    {
        $f = $this->fixture('emergency');
        $this->withdraw($f);
        $other = User::factory()->create(['role' => 'professional']);
        PsychologyProfessional::create(['user_account_id' => $other->id, 'first_name' => 'Other', 'last_name' => 'Professional', 'email' => $other->email]);

        $this->actingAs($other)->get(route('professional.withdrawals.show', $f['r']->id))->assertNotFound();
        $this->post(route('professional.withdrawals.review', $f['r']->id), ['outcome' => 'no_immediate_risk', 'notes' => 'Not my case but trying anyway to record.'])->assertNotFound();
        $this->actingAs($f['au'])->post(route('moderator.referral-withdrawals.review', $f['r']->id), ['outcome' => 'no_immediate_risk', 'notes' => 'An Adviser cannot record the safety review.'])->assertForbidden();
        $this->assertSame(Referral::STATUS_WITHDRAWAL_REVIEW, $f['r']->fresh()->status);
    }

    public function test_moderators_are_reminded_every_15_minutes_until_the_review_is_recorded(): void
    {
        $f = $this->fixture('emergency');
        $this->withdraw($f);
        $title = 'Reminder: withdrawal safety review waiting';
        $service = app(ReferralWithdrawal::class);

        $this->assertSame(0, $service->remindPending(), 'Nothing is due before 15 minutes.');
        $this->travel(16)->minutes();
        $this->assertSame(1, $service->remindPending());
        $this->assertSame(0, $service->remindPending(), 'One reminder per 15 minutes.');
        $this->assertSame(1, Notification::where('user_account_id', $f['mu']->id)->where('title', $title)->count());
        $this->travel(16)->minutes();
        $this->assertSame(1, $service->remindPending());

        $service->recordSafetyReview($f['r']->fresh(), $f['mu'], ReferralWithdrawal::OUTCOME_NO_RISK, 'Spoke with the Seeker; no immediate risk found.');
        $this->travel(16)->minutes();
        $this->assertSame(0, $service->remindPending(), 'A recorded review stops the reminders.');
    }

    public function test_the_professional_keeps_audited_emergency_identity_access_during_the_review(): void
    {
        $f = $this->fixture('emergency');
        $f['session']->update(['risk_level' => 'emergency', 'requires_immediate_action' => true]);
        EmergencyAlert::create(['session_id' => $f['session']->id, 'seeker_id' => $f['seeker']->id,
            'alert_type' => 'safety_threat', 'trigger_reason' => 'Immediate threat', 'status' => 'referred']);
        $vault = app(IdentityVaultService::class);
        $this->assertTrue($vault->canEmergencyRead($f['pu'], $f['session']->fresh()));

        $this->withdraw($f);
        $this->assertSame(Referral::STATUS_WITHDRAWAL_REVIEW, $f['r']->fresh()->status);
        $this->assertTrue($vault->canEmergencyRead($f['pu'], $f['session']->fresh()));

        $app = app(ReferralWithdrawal::class);
        $app->recordSafetyReview($f['r']->fresh(), $f['pu'], ReferralWithdrawal::OUTCOME_NO_RISK, 'Spoke with the Seeker; no immediate risk found.');
        $this->assertFalse($vault->canEmergencyRead($f['pu'], $f['session']->fresh()), 'Access ends once the referral is withdrawn.');
    }

    public function test_the_migration_converts_earlier_withdrawals(): void
    {
        $f = $this->fixture();
        $migration = require database_path('migrations/2026_12_17_000001_add_seeker_withdrawal_to_referrals.php');
        $migration->down();
        $closedAt = now()->subDays(2)->startOfSecond();
        DB::table('referrals')->where('id', $f['r']->id)->update(['status' => 'closed', 'help_seeker_consent' => false,
            'closed_date' => $closedAt, 'closure_notes' => 'Help Seeker withdrew referral consent.']);
        $staffClosed = DB::table('referrals')->insertGetId(['session_id' => $f['session']->id, 'helper_id' => $f['r']->helper_id, 'status' => 'closed',
            'help_seeker_consent' => true, 'priority_level' => 'low', 'closure_notes' => 'Closed by staff.', 'referral_date' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $migration->up();

        $converted = Referral::find($f['r']->id);
        $this->assertSame(Referral::STATUS_WITHDRAWN, $converted->status);
        $this->assertSame($closedAt->toDateTimeString(), $converted->withdrawn_at->toDateTimeString());
        $this->assertSame('closed', DB::table('referrals')->where('id', $staffClosed)->value('status'), 'A referral staff closed stays closed.');
    }
}
