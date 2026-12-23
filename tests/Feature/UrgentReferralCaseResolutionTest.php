<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Services\ReferralForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Panel, Dec 23: one urgency scale (Routine / Priority / Urgent) that the Helper's choice sets, Urgent first,
 * and one case resolution: an outcome when the emergency ends, and the case resolved once its referral finishes.
 */
class UrgentReferralCaseResolutionTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Model events stay real: the referral finishing is what resolves the case.
        Event::fake([\Illuminate\Broadcasting\BroadcastEvent::class]);
    }

    private function records(): array
    {
        $adviserUser = User::factory()->create(['role' => 'adviser']);
        $adviser = Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Case', 'last_name' => 'Coordinator', 'email' => $adviserUser->email]);
        $helperUser = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'adviser_id' => $adviser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $helperUser->email]);
        $seekerUser = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'CalmRiver'.$seekerUser->id]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'review_adviser_id' => $adviser->id, 'session_status' => 'active',
            'session_type' => 'chat', 'start_time' => now(), 'helper_accepted_at' => now(), 'created_date' => now()]);
        $this->conversationFixture($session);

        return [$adviserUser, $helperUser, $session];
    }

    #[TestWith(['routine', 'low', 'Routine'])]
    #[TestWith(['priority', 'moderate', 'Priority'])]
    #[TestWith(['urgent', 'high', 'Urgent'])]
    #[TestWith(['emergency', 'high', 'Urgent'])]
    public function test_the_helpers_urgency_sets_the_referral_priority(string $chosen, string $stored, string $label): void
    {
        [$adviser, $helper, $session] = $this->records();
        $this->actingAs($helper)->postJson(route('helper.session.referral.consent', $session), [
            'summary' => 'Seeker would benefit from a psychologist.', 'form_version' => ReferralForm::VERSION,
            'indicators' => [ReferralForm::INDICATORS[0]], 'adviser_notes' => 'Talked through options; Seeker agreed to hear about a referral.',
            'recommended_urgency' => $chosen,
        ])->assertOk();

        $referral = Referral::sole();
        $this->assertSame($stored, $referral->priority_level);
        $this->assertSame($label, $referral->priority_label);
        $this->assertSame($stored === 'high', $referral->isUrgent());
        $this->actingAs($adviser)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()->assertSee($label);
        if ($stored === 'high') {
            $this->assertDatabaseHas('notifications', ['user_account_id' => $adviser->id, 'title' => 'Urgent referral request']);
        }
    }

    public function test_urgent_referrals_are_listed_first_and_counted(): void
    {
        [$adviser, $helper, $session] = $this->records();
        $make = fn (string $priority, string $reason, $at) => tap(Referral::create(['session_id' => $session->id, 'helper_id' => $session->helper_id, 'adviser_id' => $adviser->adviser->id,
            'status' => 'pending_adviser', 'priority_level' => $priority, 'referral_reason' => $reason, 'referral_date' => $at]), fn ($r) => $r->forceFill(['created_at' => $at])->save());
        $make('low', 'Newest routine referral', now());
        $make('high', 'Older urgent referral', now()->subDays(2));
        $make('emergency', 'Legacy emergency referral', now()->subDays(3));

        $this->actingAs($adviser)->get(route('adviser.referrals'))->assertOk()
            ->assertSee('Urgent referrals')->assertDontSee('Emergency Cases')
            ->assertSeeInOrder(['Urgent', 'Urgent', 'Routine']);
        $this->assertSame(2, Referral::urgent()->count());
        $this->assertSame(['high', 'emergency', 'low'], Referral::urgentFirst()->orderByDesc('created_at')->pluck('priority_level')->all());
    }

    public function test_resolving_needs_one_outcome_and_the_case_waits_for_its_referral(): void
    {
        [$adviser, $helper, $session] = $this->records();
        $alert = EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $session->seeker_id, 'adviser_id' => $adviser->adviser->id, 'trigger_reason' => 'Synthetic emergency']);
        $proUser = User::factory()->create(['role' => 'professional']);
        $pro = PsychologyProfessional::create(['user_account_id' => $proUser->id, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $proUser->email, 'is_available' => true, 'max_caseload' => 5]);
        $this->actingAs($adviser)->post(route('adviser.emergencies.send-referral', $alert), ['professional_id' => $pro->id, 'referral_reason' => 'Urgent psychologist support today.'])->assertSessionHasNoErrors();
        $referral = Referral::sole();
        $this->assertSame('Urgent', $referral->priority_label);

        $page = $this->get(route('adviser.emergencies.show', $alert))->assertOk()->assertSee('Case timeline');
        foreach (\App\Services\CaseResolution::OUTCOMES as $label) {
            $page->assertSee($label);
        }
        $this->post(route('adviser.emergencies.resolve', $alert), ['resolution_notes' => 'Seeker safe with family.'])->assertSessionHasErrors('resolution_outcome');
        $this->post(route('adviser.emergencies.resolve', $alert), ['resolution_outcome' => 'made_up', 'resolution_notes' => 'Seeker safe with family.'])->assertSessionHasErrors('resolution_outcome');
        $this->post(route('adviser.emergencies.resolve', $alert), ['resolution_outcome' => 'referred', 'resolution_notes' => 'Seeker safe with family; Professional follows up.'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Emergency resolved. The case is resolved when referral #'.$referral->id.' finishes.');

        $alert->refresh();
        $this->assertSame('resolved', $alert->status);
        $this->assertSame('referred', $alert->resolution_outcome);
        $this->assertNull($alert->case_resolved_at, 'The case stays open while its urgent referral is still active.');
        $this->get(route('adviser.emergencies.show', $alert))->assertOk()->assertSee('Outcome:')->assertSee('Referred to a Professional')
            ->assertSee('The case is resolved when referral #'.$referral->id.' finishes.')
            ->assertSeeInOrder(['Case timeline', 'Emergency raised', 'Urgent referral #'.$referral->id.' sent', 'Seeker agreed to the referral', 'Professional accepted', 'Referral finished', 'Emergency resolved: Referred to a Professional', 'Case resolved']);

        $this->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertSee('Linked emergency case #'.$alert->id)->assertSee('The case is resolved when this referral finishes.');

        $referral->update(['status' => Referral::STATUS_COMPLETED, 'completed_at' => now()]);
        $this->assertNotNull($alert->fresh()->case_resolved_at);
        $seekerUserId = $session->seeker->user_account_id;
        $this->assertSame(1, Notification::where('user_account_id', $seekerUserId)->where('title', 'Your urgent case is resolved')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'emergency_case_resolved']);

        // Finishing it again (a repeat save) does not resolve or notify twice.
        $referral->update(['status' => Referral::STATUS_CLOSED]);
        $this->assertSame(1, Notification::where('user_account_id', $seekerUserId)->where('title', 'Your urgent case is resolved')->count());
    }

    public function test_a_case_without_a_referral_is_resolved_with_the_emergency(): void
    {
        [$adviser, $helper, $session] = $this->records();
        $alert = EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $session->seeker_id, 'adviser_id' => $adviser->adviser->id, 'trigger_reason' => 'Synthetic emergency']);
        $this->actingAs($adviser)->post(route('adviser.emergencies.resolve', $alert), ['resolution_outcome' => 'hospital_911', 'resolution_notes' => 'Ambulance took the Seeker to hospital.'])
            ->assertSessionHas('success', 'Emergency resolved. The case is resolved.');
        $this->assertNotNull($alert->fresh()->case_resolved_at);
        $this->assertSame(1, Notification::where('user_account_id', $session->seeker->user_account_id)->where('title', 'Your urgent case is resolved')->count());
        $this->get(route('adviser.emergencies.show', $alert))->assertOk()->assertSee('Hospital or 911')->assertSee('Case resolved');
    }
}
