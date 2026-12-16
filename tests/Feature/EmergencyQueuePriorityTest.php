<?php

namespace Tests\Feature;

use App\Models\{EmergencyAlert, Helper, HelperSchedule, HelpSeeker, Notification, QueueRequest, ReadinessCheck, Session, User};
use App\Services\HelperMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\SeekerWorkflowFixtures;
use Tests\TestCase;

/** Emergencies come first: every way of matching follows the line, and an emergency can take over an offer not yet accepted. */
class EmergencyQueuePriorityTest extends TestCase
{
    use RefreshDatabase, SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp(); $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-10-19 18:00', 'Asia/Manila')->utc());
    }

    private function readyHelper(string $name = 'Ready'): Helper
    {
        $user = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $user->id, 'email' => $user->email, 'first_name' => $name, 'last_name' => 'Helper',
            'availability' => 'available', 'status' => 'available', 'competency_level' => 4, 'competency_risk_level' => 4]);
        $this->verifiedHelperFixture($helper);
        HelperSchedule::create(['helper_id' => $helper->id, 'date' => '2026-10-19', 'shift_start' => '18:00', 'shift_end' => '23:00', 'is_active' => true, 'created_by' => $user->id]);
        ReadinessCheck::create(['helper_id' => $helper->id, 'assessment_date' => now(), 'valid_until' => now()->addHours(4), 'assessment_result' => 'ready', 'is_active' => true]);

        return $helper->fresh();
    }

    private function normal(array $queue = []): Session
    {
        return $this->waiting('low', [], $queue);
    }

    private function emergency(bool $openCase = true): Session
    {
        $session = $this->waiting('emergency', ['risk_level' => 'emergency', 'requires_immediate_action' => true]);
        EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $session->seeker_id, 'trigger_reason' => 'Emergency reported',
            'status' => $openCase ? 'notified' : 'resolved', 'resolved_at' => $openCase ? null : now()]);

        return $session->fresh();
    }

    private function waiting(string $priority, array $data = [], array $queue = []): Session
    {
        $user = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Line'.$user->id]);
        $this->consentFixture($user);
        $request = QueueRequest::create($queue + ['seeker_id' => $seeker->id, 'request_date' => now(), 'queued_at' => now(), 'request_status' => 'waiting', 'priority_level' => $priority]);
        $this->travel(1)->seconds();

        return Session::create($data + ['seeker_id' => $seeker->id, 'queue_request_id' => $request->id, 'risk_level' => 'low', 'session_type' => 'chat',
            'session_status' => 'waiting', 'submitted_at' => now(), 'created_date' => now()]);
    }

    private function matcher(): HelperMatchingService
    {
        return app(HelperMatchingService::class);
    }

    public function test_matching_one_normal_request_gives_the_only_helper_to_the_waiting_emergency(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $emergency = $this->emergency();

        // A trigger for the normal request alone (for example after a Helper declined) still follows the line.
        $this->matcher()->processQueueRequest($normal->queue);

        $this->assertSame($helper->id, $emergency->fresh()->helper_id);
        $this->assertNull($normal->fresh()->helper_id);
        $this->assertSame('waiting', $normal->queue->fresh()->request_status);
    }

    public function test_an_emergency_waiting_for_an_adviser_holds_nobody_and_the_moderator_sees_why(): void
    {
        $helper = $this->readyHelper();
        $blocked = $this->emergency(openCase: false);
        $normal = $this->normal();

        $this->matcher()->processQueueRequest($normal->queue);
        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $this->assertNull($blocked->fresh()->helper_id);

        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        \App\Models\Moderator::create(['user_account_id' => $moderator->id, 'first_name' => 'Mona', 'last_name' => 'Cruz', 'email' => $moderator->email]);
        $this->actingAs($moderator)->get(route('moderator.queue'))->assertOk()->assertSee('Needs Adviser review');
    }

    public function test_an_emergency_takes_over_an_offer_the_helper_has_not_accepted_and_the_other_seeker_stays_first(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $this->matcher()->processQueueRequest($normal->queue);
        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $laterNormal = $this->normal();

        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($emergency->queue);

        $this->assertSame($helper->id, $emergency->fresh()->helper_id);
        $moved = $normal->fresh();
        $this->assertNull($moved->helper_id);
        $this->assertSame('waiting', $moved->session_status);
        $this->assertSame('withdrawn_for_emergency', $moved->match_status);
        $this->assertNotNull($moved->queue->bumped_for_emergency_at);
        $this->assertSame('waiting', $moved->queue->request_status);
        $this->assertSame(1, $this->app->make(\App\Services\QueueManagementService::class)->position($moved->queue));
        $this->assertSame(2, $this->app->make(\App\Services\QueueManagementService::class)->position($laterNormal->queue));

        $seekerNotice = Notification::where('user_account_id', $moved->seeker->user_account_id)->where('title', "We're still finding your Helper")->firstOrFail();
        $this->assertSame("You're first in line and will be connected as soon as one is free.", $seekerNotice->message);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->user_account_id,
            'message' => 'This offer was withdrawn so you can take an emergency request. Please review the new request.']);
        $this->assertDatabaseHas('queue_assignment_attempts', ['session_id' => $moved->id, 'outcome' => 'moved_to_emergency']);

        $this->actingAs($moved->seeker->user)->get(route('request.matching'))->assertOk()
            ->assertSee("We're still finding your Helper", false)
            ->assertSee("You're first in line and will be connected as soon as one is free.", false)
            ->assertSee('Self-help while I wait')->assertSee('Stay in line');
    }

    public function test_an_accepted_offer_a_scheduled_one_or_a_seeker_moved_before_is_never_taken(): void
    {
        foreach (['accepted', 'scheduled', 'moved before'] as $case) {
            Session::query()->update(['helper_id' => null]);
            QueueRequest::query()->update(['request_status' => 'cancelled']);
            $helper = $this->readyHelper(ucfirst(str_replace(' ', '', $case)));
            $normal = $this->normal(match ($case) {
                'scheduled' => ['scheduled_date' => now()->addHour()],
                'moved before' => ['bumped_for_emergency_at' => now()->subMinutes(10)],
                default => [],
            });
            $this->matcher()->manualAssign($normal->queue, $helper->id, false, false, 'automatic');
            if ($case === 'accepted') $normal->fresh()->update(['helper_accepted_at' => now()]);
            if ($case === 'scheduled') $normal->queue->update(['scheduled_date' => now()->addHour()]);
            $emergency = $this->emergency();

            $this->matcher()->processQueueRequest($emergency->queue);

            $this->assertSame($helper->id, $normal->fresh()->helper_id, "The $case offer kept its Helper.");
            $this->assertNull($emergency->fresh()->helper_id, "The emergency waited ($case).");
            $helper->user->update(['is_active' => false]);
        }
    }

    public function test_no_offer_is_taken_when_another_qualified_helper_is_free(): void
    {
        $first = $this->readyHelper('First');
        $normal = $this->normal();
        $this->matcher()->manualAssign($normal->queue, $first->id, false, false, 'automatic');
        $second = $this->readyHelper('Second');
        $emergency = $this->emergency();

        $this->matcher()->processQueueRequest($emergency->queue);

        $this->assertSame($second->id, $emergency->fresh()->helper_id);
        $this->assertSame($first->id, $normal->fresh()->helper_id);
        $this->assertNull($normal->queue->fresh()->bumped_for_emergency_at);
    }

    public function test_a_helper_not_trained_for_emergencies_keeps_their_offer(): void
    {
        $helper = $this->readyHelper();
        $helper->update(['competency_level' => 2, 'competency_risk_level' => 2]);
        $normal = $this->normal();
        $this->matcher()->processQueueRequest($normal->queue);
        $this->assertSame($helper->id, $normal->fresh()->helper_id);

        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($emergency->queue);

        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $this->assertNull($emergency->fresh()->helper_id);
    }
}
