<?php

namespace Tests\Feature;

use App\Models\{EmergencyAlert, Helper, HelperSchedule, HelpSeeker, Notification, QueueRequest, ReadinessCheck, Session, User};
use App\Services\HelperMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\SeekerWorkflowFixtures;
use Tests\TestCase;

/** Emergencies come first: every way of matching follows the line, and an emergency and another request can wait for the same Helper, who chooses one. */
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

    private function accept(Helper $helper, Session $session): void
    {
        app(\App\Services\SeekerWorkflowService::class)->accept($helper->user, $session->fresh());
    }

    public function test_one_helper_gets_both_a_waiting_normal_request_and_a_waiting_emergency(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $emergency = $this->emergency();

        // A trigger for the normal request alone still follows the line: the emergency is offered first, then the normal one beside it.
        $this->matcher()->processQueueRequest($normal->queue);

        $this->assertSame($helper->id, $emergency->fresh()->helper_id);
        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $this->assertSame('assigned', $normal->queue->fresh()->request_status);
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

    public function test_an_emergency_joins_a_normal_offer_and_the_helper_sees_both_emergency_first(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $this->matcher()->processQueueRequest($normal->queue);
        $emergency = $this->emergency();

        $this->matcher()->processQueueRequest($emergency->queue);

        $this->assertSame($helper->id, $emergency->fresh()->helper_id);
        $this->assertSame($helper->id, $normal->fresh()->helper_id, 'The normal request stays with the Helper until they choose.');
        $this->assertNull($normal->queue->fresh()->bumped_for_emergency_at);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->user_account_id, 'title' => 'You have two requests']);

        $page = $this->actingAs($helper->user)->get(route('helper.cases'))->assertOk()
            ->assertSee('You have two requests')
            ->assertSee("Accept the one you'll take; the other goes back to the queue.", false)
            ->assertSee('data-emergency-tag', false);
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, $normal->fresh()->reference_number), strpos($html, $emergency->fresh()->reference_number), 'The emergency is listed first.');

        $this->get(route('helper.session.pre-assessment', $normal->id))->assertOk()
            ->assertSee('An emergency request is also waiting for you.')->assertSee('If you accept this one, the other goes back to the queue.');

        $capacity = \Illuminate\Support\Facades\Blade::render('<x-helper-capacity :helper="$helper" />', ['helper' => $helper->fresh()]);
        $this->assertStringContainsString('0/1 live session', $capacity);
        $this->assertStringContainsString('Requests waiting: 2', $capacity);
        $this->assertStringContainsString('<strong>0/', $capacity, 'Requests waiting for an answer do not use duty sessions.');
    }

    public function test_a_normal_request_joins_an_emergency_offer(): void
    {
        $helper = $this->readyHelper();
        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($emergency->queue);
        $normal = $this->normal();

        $this->matcher()->processQueueRequest($normal->queue);

        $this->assertSame($helper->id, $emergency->fresh()->helper_id);
        $this->assertSame($helper->id, $normal->fresh()->helper_id);
    }

    public function test_accepting_the_emergency_returns_the_normal_request_first_in_line(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $this->matcher()->processQueueRequest($normal->queue);
        $laterNormal = $this->normal();
        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($emergency->queue);

        $this->accept($helper, $emergency);

        $this->assertNotNull($emergency->fresh()->helper_accepted_at);
        $moved = $normal->fresh();
        $this->assertNull($moved->helper_id);
        $this->assertSame('waiting', $moved->session_status);
        $this->assertSame('withdrawn_for_emergency', $moved->match_status);
        $this->assertNotNull($moved->queue->bumped_for_emergency_at);
        $this->assertSame('waiting', $moved->queue->request_status);
        $this->assertSame(1, $this->app->make(\App\Services\QueueManagementService::class)->position($moved->queue));
        $this->assertSame(2, $this->app->make(\App\Services\QueueManagementService::class)->position($laterNormal->queue));

        $seekerNotice = Notification::where('user_account_id', $moved->seeker->user_account_id)->where('title', 'Your Helper was needed for an urgent case')->firstOrFail();
        $this->assertSame("You're first in line and will be connected as soon as a Helper is free.", $seekerNotice->message);
        $this->assertDatabaseHas('queue_assignment_attempts', ['session_id' => $moved->id, 'outcome' => 'moved_to_emergency']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'offer_released_for_other_request', 'target_id' => $moved->id]);

        $this->actingAs($moved->seeker->user)->get(route('request.matching'))->assertOk()
            ->assertSee('Your Helper was needed for an urgent case')
            ->assertSee("You're first in line and will be connected as soon as a Helper is free.", false)
            ->assertSee('Self-help while I wait')->assertSee('Stay in line');

        $capacity = \Illuminate\Support\Facades\Blade::render('<x-helper-capacity :helper="$helper" />', ['helper' => $helper->fresh()]);
        $this->assertStringContainsString('1/1 live session', $capacity);
        $this->assertStringNotContainsString('Requests waiting', $capacity);
    }

    public function test_accepting_the_normal_request_sends_the_emergency_to_the_next_free_helper_and_tells_the_moderators(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $this->matcher()->processQueueRequest($normal->queue);
        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($emergency->queue);
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $other = $this->readyHelper('Other');

        $this->accept($helper, $normal);

        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $this->assertNotNull($normal->fresh()->helper_accepted_at);
        $this->assertSame($other->id, $emergency->fresh()->helper_id, 'The emergency went straight to the next free Helper.');
        $this->assertDatabaseHas('notifications', ['user_account_id' => $moderator->id, 'title' => 'Emergency support needs another Helper']);
        $this->assertDatabaseHas('queue_assignment_attempts', ['session_id' => $emergency->id, 'helper_id' => $helper->id, 'outcome' => 'helper_chose_other']);
    }

    public function test_declining_one_request_keeps_the_other(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $this->matcher()->processQueueRequest($normal->queue);
        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($emergency->queue);

        $this->actingAs($helper->user)->post(route('helper.cases.decline', $emergency->id), ['reason' => 'fatigue'])->assertRedirect();

        $this->assertNotSame($helper->id, $emergency->fresh()->helper_id);
        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $this->assertSame('helper_assigned', $normal->fresh()->session_status);
    }

    public function test_the_maintenance_pass_keeps_both_offers(): void
    {
        $helper = $this->readyHelper();
        $normal = $this->normal();
        $emergency = $this->emergency();
        $this->matcher()->processQueueRequest($normal->queue);

        app(\App\Services\HelperWorkflowMaintenance::class)->releaseUnavailableRecommendations();

        $this->assertSame($helper->id, $normal->fresh()->helper_id);
        $this->assertSame($helper->id, $emergency->fresh()->helper_id);
    }

    public function test_two_normal_requests_or_two_emergencies_never_wait_together(): void
    {
        $helper = $this->readyHelper();
        $first = $this->normal();
        $second = $this->normal();
        $this->matcher()->matchWaitingRequests();
        $this->assertSame($helper->id, $first->fresh()->helper_id);
        $this->assertNull($second->fresh()->helper_id);

        $first->fresh()->update(['session_status' => 'cancelled', 'helper_id' => null]);
        $first->queue->update(['request_status' => 'cancelled']);
        $second->queue->update(['request_status' => 'cancelled']);
        $one = $this->emergency();
        $two = $this->emergency();
        $this->matcher()->matchWaitingRequests();
        $this->assertSame($helper->id, $one->fresh()->helper_id);
        $this->assertNull($two->fresh()->helper_id);
    }

    public function test_an_accepted_offer_or_a_scheduled_one_never_gets_a_second_request(): void
    {
        foreach (['accepted', 'scheduled'] as $case) {
            Session::query()->update(['helper_id' => null]);
            QueueRequest::query()->update(['request_status' => 'cancelled']);
            $helper = $this->readyHelper(ucfirst($case));
            $normal = $this->normal($case === 'scheduled' ? ['scheduled_date' => now()->addHour()] : []);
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

    public function test_a_free_helper_takes_the_emergency_before_any_helper_gets_two(): void
    {
        $first = $this->readyHelper('First');
        $normal = $this->normal();
        $this->matcher()->manualAssign($normal->queue, $first->id, false, false, 'automatic');
        $second = $this->readyHelper('Second');
        $emergency = $this->emergency();

        $this->matcher()->processQueueRequest($emergency->queue);

        $this->assertSame($second->id, $emergency->fresh()->helper_id);
        $this->assertSame($first->id, $normal->fresh()->helper_id);
        $this->assertSame(1, Session::where('helper_id', $first->id)->count());
    }

    public function test_a_helper_not_trained_for_emergencies_gets_only_their_normal_request(): void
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
