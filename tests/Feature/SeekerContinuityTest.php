<?php

namespace Tests\Feature;

use App\Models\{ConcernCategory, HelpSeeker, Helper, HelperSchedule, Notification, QueueRequest, ReadinessCheck, Session, SessionReport, User};
use App\Services\HelperMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** One-click start from the brief, the Seeker's history in the brief, and asking for the same Helper again. */
class SeekerContinuityTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-08 19:00', 'Asia/Manila')->utc());
        config(['app.relax_duty_hours' => false, 'app.enforce_duty_hours' => true]);
        $this->withoutVite();
    }

    private function helper(string $first = 'Test'): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Helper', 'email' => $user->email, 'status' => 'offline', 'availability' => 'available', 'competency_level' => 3]);
        $this->verifiedHelperFixture($helper);
        HelperSchedule::create(['helper_id' => $helper->id, 'date' => now('Asia/Manila')->toDateString(), 'is_active' => true, 'created_by' => $user->id]);
        ReadinessCheck::create(['helper_id' => $helper->id, 'assessment_date' => now(), 'valid_until' => now()->addHour(), 'is_active' => true, 'assessment_result' => 'ready']);

        return $helper->fresh();
    }

    private function seeker(): HelpSeeker
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'QuietOwl'.$user->id]);
        $this->consentFixture($user->fresh());

        return $seeker;
    }

    private function waiting(HelpSeeker $seeker, array $extra = []): Session
    {
        $queue = QueueRequest::create(['seeker_id' => $seeker->id, 'request_date' => now(), 'queued_at' => now(), 'request_status' => 'waiting', 'priority_level' => 'low']);

        return Session::create(array_replace(['seeker_id' => $seeker->id, 'queue_request_id' => $queue->id, 'session_status' => 'waiting', 'workflow_state' => 'queued',
            'risk_level' => 'low', 'session_type' => 'chat', 'submitted_at' => now(), 'created_date' => now()], $extra));
    }

    private function finished(HelpSeeker $seeker, Helper $helper, array $report = []): Session
    {
        $concern = ConcernCategory::firstOrCreate(['concern_name' => 'Exam stress'], ['is_active' => true]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'concern_id' => $concern->id, 'session_status' => 'completed',
            'risk_level' => 'low', 'session_type' => 'chat', 'start_time' => now()->subDays(3), 'end_time' => now()->subDays(3)->addMinutes(25), 'submitted_at' => now()->subDays(3)]);
        SessionReport::create(array_replace(['session_id' => $session->id, 'session_summary' => 'Talked through the week.', 'observations' => 'Calm.',
            'actions_taken' => 'Listened.', 'session_result' => 'stable'], $report));

        return $session;
    }

    private function assigned(Helper $helper, ?HelpSeeker $seeker = null): Session
    {
        $session = $this->waiting($seeker ?? $this->seeker());
        app(HelperMatchingService::class)->processQueueRequest($session->queue);
        $this->assertSame($helper->id, $session->fresh()->helper_id);

        return $session->fresh();
    }

    public function test_the_brief_accepts_and_starts_the_session_in_one_click(): void
    {
        $helper = $this->helper();
        $session = $this->assigned($helper);
        $this->actingAs($helper->user)->get(route('helper.session.pre-assessment', $session->id))->assertOk()
            ->assertSee('Accept and start session')->assertSee('left to accept')->assertDontSee('Accept assignment')
            ->assertSee(route('helper.session.begin', $session->id), false);

        $this->post(route('helper.session.begin', $session->id))->assertRedirect(route('helper.session.chat', $session->id));
        $session->refresh();
        $this->assertSame('active', $session->session_status);
        $this->assertNotNull($session->helper_accepted_at);
        $seekerUser = $session->seeker->user_account_id;
        $this->assertTrue(Notification::where('user_account_id', $seekerUser)->where('title', 'Your session has started')->exists());
        $this->assertFalse(Notification::where('user_account_id', $seekerUser)->where('title', 'Helper accepted your request')->exists());

        // A second click (or a double submit) just opens the chat.
        $this->post(route('helper.session.begin', $session->id))->assertRedirect(route('helper.session.chat', $session->id));
        $this->assertSame(1, Notification::where('user_account_id', $seekerUser)->where('title', 'Your session has started')->count());
    }

    public function test_the_case_list_sends_helpers_to_the_brief_instead_of_a_separate_accept(): void
    {
        $helper = $this->helper();
        $session = $this->assigned($helper);
        $html = $this->actingAs($helper->user)->get(route('helper.cases'))->assertOk()->getContent();
        $this->assertStringContainsString(route('helper.session.pre-assessment', $session->id), $html);
        $this->assertStringNotContainsString(route('helper.cases.accept', $session->id), $html);
    }

    public function test_an_expired_recommendation_cannot_be_started(): void
    {
        $helper = $this->helper();
        $session = $this->assigned($helper);
        $session->update(['pre_session_brief_expires_at' => now()->subMinute()]);
        $this->actingAs($helper->user)->post(route('helper.session.begin', $session->id))->assertRedirect(route('helper.cases'))->assertSessionHas('error');
        $this->assertNotSame('active', $session->fresh()->session_status);
    }

    public function test_the_brief_shows_earlier_sessions_without_private_notes(): void
    {
        $helper = $this->helper();
        $other = $this->helper('Other');
        $other->update(['availability' => 'unavailable']);
        $seeker = $this->seeker();
        $this->finished($seeker, $other, ['session_result' => 'stable']);
        $this->finished($seeker, $helper, ['session_result' => 'needs_follow_up', 'follow_up_plan' => 'Check in about exam week.',
            'session_summary' => 'PRIVATE SUMMARY TEXT', 'personal_reflection' => 'PRIVATE REFLECTION TEXT']);
        $session = $this->assigned($helper, $seeker);

        $this->actingAs($helper->user)->get(route('helper.session.pre-assessment', $session->id))->assertOk()
            ->assertSee('History with COMPASS')->assertSee('Earlier sessions: 2 (with you: 1)')->assertSee('as a summary only')->assertSee('Follow-up rule')->assertSee('Needs follow-up')
            ->assertSee('Check in about exam week.')->assertSee('With you')->assertSee('Another Helper')->assertSee('Exam stress')
            ->assertDontSee('PRIVATE SUMMARY TEXT')->assertDontSee('PRIVATE REFLECTION TEXT');

        $other->update(['availability' => 'available']);
        $first = $this->assigned($other);
        $this->actingAs($other->user)->get(route('helper.session.pre-assessment', $first->id))->assertOk()->assertSee('This is their first COMPASS session.');
    }

    public function test_matching_tries_the_previous_helper_first_when_the_seeker_asks(): void
    {
        $first = $this->helper('First');
        $second = $this->helper('Second');
        $seeker = $this->seeker();
        $session = $this->waiting($seeker);

        // Who would be matched with no preference? Ask for the other one.
        DB::beginTransaction();
        app(HelperMatchingService::class)->processQueueRequest($session->queue);
        $default = $session->fresh()->helper_id;
        DB::rollBack();
        $wanted = $default === $first->id ? $second : $first;
        $this->finished($seeker, $wanted);
        $session->update(['preferred_helper_id' => $wanted->id]);

        app(HelperMatchingService::class)->processQueueRequest($session->fresh()->queue);
        $this->assertSame($wanted->id, $session->fresh()->helper_id);
        $this->actingAs($wanted->user)->get(route('helper.session.pre-assessment', $session->id))->assertOk()
            ->assertSee('This Seeker asked to talk with you again.');
    }

    public function test_another_helper_is_matched_and_told_when_the_previous_one_is_unavailable(): void
    {
        $previous = $this->helper('Previous');
        $seeker = $this->seeker();
        $this->finished($seeker, $previous);
        $previous->update(['availability' => 'unavailable']);
        $replacement = $this->helper('Replacement');
        $session = $this->waiting($seeker, ['preferred_helper_id' => $previous->id]);

        app(HelperMatchingService::class)->processQueueRequest($session->queue);
        $this->assertSame($replacement->id, $session->fresh()->helper_id);
        $this->actingAs($replacement->user)->get(route('helper.session.pre-assessment', $session->id))->assertOk()
            ->assertSee("This Seeker asked for their previous Helper, who isn't available right now.", false);
    }

    public function test_the_request_form_offers_the_same_helper_only_after_a_finished_session(): void
    {
        $previous = $this->helper('Previous');
        $concern = ConcernCategory::firstOrCreate(['concern_name' => 'Family'], ['is_active' => true]);
        $returning = $this->seeker();
        $this->finished($returning, $previous);
        $request = Session::create(['seeker_id' => $returning->id, 'concern_id' => $concern->id, 'risk_level' => 'low', 'session_status' => 'screening_completed',
            'workflow_state' => 'session_preferences_required']);

        $this->actingAs($returning->user)->get(route('request.preferences'))->assertOk()->assertSee('Talk with my previous Helper again');
        $this->post(route('request.preferences.process'), ['support_mode' => 'chat', 'preferred_language' => 'English', 'same_helper' => '1'])->assertRedirect();
        $this->assertSame($previous->id, $request->fresh()->preferred_helper_id);

        $newcomer = $this->seeker();
        Session::create(['seeker_id' => $newcomer->id, 'concern_id' => $concern->id, 'risk_level' => 'low', 'session_status' => 'screening_completed',
            'workflow_state' => 'session_preferences_required']);
        $this->actingAs($newcomer->user)->get(route('request.preferences'))->assertOk()->assertDontSee('Talk with my previous Helper again');
    }

    public function test_the_helper_must_open_the_brief_with_the_history_before_accepting(): void
    {
        $helper = $this->helper();
        $seeker = $this->seeker();
        $this->finished($seeker, $helper);
        $session = $this->assigned($helper, $seeker);

        // Accepting straight from a link or an old page goes to the brief first.
        $this->actingAs($helper->user)->post(route('helper.cases.accept', $session->id))
            ->assertRedirect(route('helper.session.pre-assessment', $session->id))
            ->assertSessionHas('info', "Read the Seeker's session history in the brief before you accept.");
        $this->post(route('helper.session.begin', $session->id))->assertRedirect(route('helper.session.pre-assessment', $session->id));
        $this->assertNull($session->fresh()->helper_accepted_at);

        $this->get(route('helper.cases'))->assertOk()->assertSee('Earlier sessions: 1 (with you: 1). Summaries in the brief');
        $this->get(route('helper.session.pre-assessment', $session->id))->assertOk()->assertSee('History with COMPASS');
        $this->post(route('helper.session.begin', $session->id))->assertRedirect(route('helper.session.chat', $session->id));
        $this->assertNotNull($session->fresh()->helper_accepted_at);
    }

    public function test_the_brief_lists_every_earlier_session_and_marks_emergencies_and_referrals(): void
    {
        $helper = $this->helper();
        $other = $this->helper('Other');
        $seeker = $this->seeker();
        $sessions = collect(range(1, 5))->map(fn () => $this->finished($seeker, $other));
        \App\Models\EmergencyAlert::create(['session_id' => $sessions[0]->id, 'seeker_id' => $seeker->id, 'trigger_reason' => 'Emergency reported', 'status' => 'resolved', 'resolved_at' => now()]);
        DB::table('referrals')->insert(['session_id' => $sessions[1]->id, 'helper_id' => $other->id, 'status' => 'completed', 'referral_reason' => 'Ongoing support',
            'referral_date' => now(), 'priority_level' => 'moderate', 'created_at' => now(), 'updated_at' => now()]);
        $other->update(['availability' => 'unavailable', 'status' => 'offline']); // only the first Helper can take the new request
        $session = $this->assigned($helper, $seeker);

        $this->actingAs($helper->user)->get(route('helper.session.pre-assessment', $session->id))->assertOk()
            ->assertSee('Earlier sessions: 5 (with you: 0)')->assertSee('1 with an emergency report; 1 with a referral to a Professional.')
            ->assertSee('Emergency reported')->assertSee('Referred to a Professional')->assertSee('Show all 5 sessions');
    }
}
