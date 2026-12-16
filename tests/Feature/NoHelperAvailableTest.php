<?php

namespace Tests\Feature;

use App\Models\{ConcernCategory, EmergencyResource, Helper, HelperSchedule, HelpSeeker, QueueRequest, ReadinessCheck, Session, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A Seeker cannot start a request while no Helper can take a session; a pop-up says so and lists the hotlines. */
class NoHelperAvailableTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    private const TITLE = 'No Helpers are available right now';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-08 19:00', 'Asia/Manila')->utc());
        config(['app.require_available_helper' => true, 'app.relax_duty_hours' => false, 'app.enforce_duty_hours' => true]);
        EmergencyResource::forceCreate(['agency_name' => 'NCMH Crisis Hotline', 'hotline' => '1553', 'description' => 'Free, 24/7', 'status' => 'active', 'visibility' => 'public']);
    }

    private function seeker(): User
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Waiting'.$user->id, 'age' => 20, 'gender' => 'prefer-not-to-say']);
        $this->consentFixture($user->fresh());

        return $user->fresh();
    }

    private function helperOnDuty(): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Duty', 'last_name' => 'Helper', 'email' => $user->email, 'status' => 'offline', 'availability' => 'available', 'competency_level' => 3]);
        $this->verifiedHelperFixture($helper);
        HelperSchedule::create(['helper_id' => $helper->id, 'date' => now('Asia/Manila')->toDateString(), 'is_active' => true, 'created_by' => $user->id]);
        ReadinessCheck::create(['helper_id' => $helper->id, 'assessment_date' => now(), 'valid_until' => now()->addHour(), 'is_active' => true, 'assessment_result' => 'ready']);

        return $helper->fresh();
    }

    public function test_starting_a_request_with_no_helper_available_shows_the_popup_with_hotlines(): void
    {
        $user = $this->seeker();

        $this->actingAs($user)->get(route('request.screening'))
            ->assertRedirect(route('seeker.dashboard'))->assertSessionHas('no_helpers_available');
        $this->get(route('seeker.dashboard'))->assertOk()
            ->assertSee(self::TITLE)->assertSee('Please try again later.')
            ->assertSee('NCMH Crisis Hotline')->assertSee('1553')->assertSee('Self-help resources');
    }

    public function test_the_popup_does_not_show_when_a_helper_is_available(): void
    {
        $this->helperOnDuty();
        $user = $this->seeker();

        $this->actingAs($user)->get(route('request.screening'))->assertOk();
        $this->get(route('seeker.dashboard'))->assertOk()->assertDontSee(self::TITLE);
    }

    public function test_submitting_when_every_helper_went_offline_is_refused_without_creating_a_request(): void
    {
        $helper = $this->helperOnDuty();
        $user = $this->seeker();
        $this->actingAs($user)->get(route('request.screening'))->assertOk();
        $helper->update(['availability' => 'unavailable']);

        $concern = ConcernCategory::firstOrCreate(['concern_name' => 'Academic Stress'], ['is_active' => true]);
        $this->post(route('request.screening.process'), ['immediate_intent' => 'no', 'concern_id' => $concern->id])
            ->assertRedirect(route('seeker.dashboard'))->assertSessionHas('no_helpers_available');
        $this->assertSame(0, Session::where('seeker_id', $user->helpSeeker->id)->count());
    }

    public function test_a_seeker_already_waiting_keeps_their_place(): void
    {
        $user = $this->seeker();
        $queue = QueueRequest::create(['seeker_id' => $user->helpSeeker->id, 'request_date' => now(), 'queued_at' => now(), 'request_status' => 'waiting', 'priority_level' => 'low']);
        Session::create(['seeker_id' => $user->helpSeeker->id, 'queue_request_id' => $queue->id, 'session_status' => 'waiting', 'workflow_state' => 'queued',
            'risk_level' => 'low', 'session_type' => 'chat', 'submitted_at' => now(), 'created_date' => now()]);

        $this->actingAs($user)->get(route('request.screening'))->assertRedirect(route('request.matching'));
        $this->get(route('request.matching'))->assertOk()->assertDontSee(self::TITLE);
    }

    public function test_outside_operating_hours_the_popup_says_when_support_is_open(): void
    {
        $this->helperOnDuty();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-09 03:00', 'Asia/Manila')->utc());
        $user = $this->seeker();

        $this->actingAs($user)->get(route('request.screening'))->assertRedirect(route('seeker.dashboard'));
        $this->get(route('seeker.dashboard'))->assertOk()->assertSee(self::TITLE)
            ->assertSee(app(\App\Services\OperatingHoursService::class)->message());
    }
}
