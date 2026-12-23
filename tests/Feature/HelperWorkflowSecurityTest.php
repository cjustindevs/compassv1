<?php

namespace Tests\Feature;

use App\Models\AdviserFeedback;
use App\Models\Helper;
use App\Models\HelperCompetencyHistory;
use App\Models\HelperSchedule;
use App\Models\HelpSeeker;
use App\Models\Message;
use App\Models\QueueRequest;
use App\Models\Session;
use App\Models\SessionReport;
use App\Models\User;
use App\Services\HelperEligibilityService;
use App\Services\HelperReadinessService;
use App\Services\HelperWorkflowMaintenance;
use App\Services\SeekerWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HelperWorkflowSecurityTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.helper_documents_disk' => 'local']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-09-16 20:00', 'Asia/Manila')->utc());
    }

    private function helper(bool $verified = true): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Test', 'last_name' => 'Helper', 'email' => $user->email, 'status' => 'available', 'availability' => 'available', 'competency_level' => 3, 'competency_risk_level' => 3]);
        if ($verified) {
            $this->verifiedHelperFixture($helper);
        }
        HelperSchedule::create(['helper_id' => $helper->id, 'date' => now('Asia/Manila')->toDateString(), 'created_by' => $user->id, 'is_active' => true]);
        $this->actingAs($user);
        app(HelperReadinessService::class)->submit($user, $this->readiness());

        return $helper->fresh();
    }

    private function readiness(array $overrides = []): array
    {
        return array_replace(['emotionally_ready' => true, 'willing_to_listen' => true, 'stress_level' => 'low', 'availability_status' => 'available', 'exercise_completed' => 'completed', 'skills_confirmed' => HelperReadinessService::SKILLS], $overrides);
    }

    private function groupedReadiness(array $overrides = []): array
    {
        $data = $this->readiness();
        unset($data['skills_confirmed']);

        return array_replace($data, ['readiness_form_version' => HelperReadinessService::GROUPED_VERSION,
            'listener_skills_ready' => '1'], $overrides);
    }

    public function test_single_skill_confirmation_is_explicit_and_preserves_readiness_and_competency_rules(): void
    {
        $helper = $this->helper();
        $this->travel(30)->minutes();
        $page = $this->get(route('helper.readiness', ['refresh' => 1]))->assertOk()->assertSee('Prepared to use these listening skills?')
            ->assertSee('Not right now')->assertDontSee('name="skills_confirmed[]"', false);
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//input[@name="listener_skills_ready"]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="listener_skills_ready" and @checked]')->length);
        $competency = $helper->competency_level;
        $this->post(route('helper.readiness.store'), $this->groupedReadiness())->assertRedirect(route('helper.dashboard'))->assertSessionHasNoErrors();
        $check = $helper->fresh()->getCurrentReadiness();
        $this->assertTrue($check->isReady());
        $this->assertSame(HelperReadinessService::SKILLS, $check->skills_confirmed);
        $this->assertSame(HelperReadinessService::GROUPED_VERSION, $check->form_version);
        $this->assertSame($competency, $helper->fresh()->competency_level);
        $this->assertSame('00:00', $check->valid_until->timezone('Asia/Manila')->format('H:i'));
        $this->get(route('helper.readiness'))->assertOk()->assertSee("You're all set to help", false);
        $this->get(route('helper.readiness', ['refresh' => 1]))->assertOk()->assertDontSee('value="1" required checked', false);
    }

    public function test_not_right_now_and_other_negative_answers_can_be_submitted_and_supersede_passed_readiness(): void
    {
        $helper = $this->helper();
        $this->travel(30)->minutes();
        $oldCheck = $helper->getCurrentReadiness();
        $this->post(route('helper.readiness.store'), $this->groupedReadiness(['listener_skills_ready' => '0']))
            ->assertRedirect(route('helper.dashboard'))->assertSessionHasNoErrors();
        $check = $helper->fresh()->latestReadiness;
        $this->assertSame('not_ready', $check->assessment_result);
        $this->assertSame([], $check->skills_confirmed);
        $this->assertSame(HelperReadinessService::GROUPED_VERSION, $check->form_version);
        $this->assertFalse($oldCheck->fresh()->is_active);
        $this->assertFalse($helper->fresh()->isReady());
        $this->assertSame('unavailable', $helper->fresh()->availability);
        $this->assertFalse(app(HelperEligibilityService::class)->allows($helper, null, true));
        $this->get(route('helper.readiness'))->assertOk()->assertDontSee('value="0" required checked', false);
        foreach ([['emotionally_ready' => '0'], ['willing_to_listen' => '0'], ['stress_level' => 'high'], ['availability_status' => 'not_ready']] as $answer) {
            $this->travel(30)->minutes();
            $this->post(route('helper.readiness.store'), $this->groupedReadiness($answer))->assertSessionHasNoErrors();
            $this->assertFalse($helper->fresh()->isReady());
            $this->assertSame('not_ready', $helper->fresh()->latestReadiness->assessment_result);
            $this->assertSame(HelperReadinessService::SKILLS, $helper->fresh()->latestReadiness->skills_confirmed);
        }
    }

    public function test_grouped_confirmation_rejects_missing_invalid_and_contradictory_answers(): void
    {
        $helper = $this->helper();
        $count = $helper->readinessChecks()->count();
        $missing = $this->groupedReadiness();
        unset($missing['listener_skills_ready']);
        $this->postJson(route('helper.readiness.store'), $missing)->assertUnprocessable()->assertJsonValidationErrors('listener_skills_ready');
        $this->postJson(route('helper.readiness.store'), $this->groupedReadiness(['listener_skills_ready' => 'sometimes']))
            ->assertUnprocessable()->assertJsonValidationErrors('listener_skills_ready');
        $this->postJson(route('helper.readiness.store'), $this->groupedReadiness(['listener_skills_ready' => '0', 'skills_confirmed' => HelperReadinessService::SKILLS]))
            ->assertUnprocessable()->assertJsonValidationErrors('skills_confirmed');
        $this->postJson(route('helper.readiness.store'), $this->groupedReadiness(['readiness_form_version' => 'unsupported']))
            ->assertUnprocessable()->assertJsonValidationErrors('readiness_form_version');
        $this->assertSame($count, $helper->readinessChecks()->count());
        $this->assertTrue($helper->fresh()->isReady());
    }

    private function supportSession(Helper $helper, string $status = 'active'): Session
    {
        $user = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Seeker'.$user->id, 'age' => 20, 'gender' => 'male']);
        $this->consentFixture($user);

        return Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'risk_level' => 'low', 'session_status' => $status, 'start_time' => $status === 'active' ? now() : null, 'helper_accepted_at' => $status === 'active' ? now() : null, 'submitted_at' => now()]);
    }

    private function summary(array $overrides = []): array
    {
        return array_replace(['session_summary' => 'Peer support discussion.', 'observations' => 'Seeker described academic stress. They spoke more openly as the session went on.', 'actions_taken' => 'Listened and discussed resources.', 'session_result' => 'stable'], $overrides);
    }

    public function test_unverified_helpers_can_use_portal_but_cannot_receive_assignments(): void
    {
        $helper = $this->helper(false);
        foreach (['helper.dashboard', 'helper.profile', 'helper.calendar', 'helper.readiness', 'helper.competency', 'helper.self-help'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->assertFalse(app(HelperEligibilityService::class)->allows($helper));
        $this->assertContains('Institutional verification and training approval are required.', app(HelperEligibilityService::class)->reasons($helper));
    }

    public function test_readiness_expires_at_the_end_of_the_duty_day_and_latest_failure_wins(): void
    {
        $helper = $this->helper();
        $this->travel(30)->minutes();
        $check = $helper->getCurrentReadiness();

        // The helper is rostered for the whole of 2026-09-16, so readiness is
        // valid to the end of that duty day rather than the default four hours.
        $this->assertSame('00:00', $check->valid_until->timezone('Asia/Manila')->format('H:i'));
        $this->assertSame('2026-09-17', $check->valid_until->timezone('Asia/Manila')->format('Y-m-d'));
        $this->assertSame(HelperReadinessService::VERSION, $check->form_version);
        $this->assertCount(5, $check->skills_confirmed);
        app(HelperReadinessService::class)->submit($helper->user, $this->readiness(['stress_level' => 'high']));
        $this->assertFalse($helper->fresh()->isReady());
        $this->assertFalse($check->fresh()->is_active);
        $this->get(route('helper.dashboard'))->assertOk();
    }

    public function test_return_from_unavailable_requires_fresh_readiness(): void
    {
        $helper = $this->helper();
        $helper->setAvailability('unavailable', 'Rest');
        $this->post(route('helper.availability.update'), ['status' => 'available'])->assertRedirect(route('helper.readiness'));
        $this->assertFalse($helper->fresh()->isReady());
    }

    public function test_summary_and_reflection_are_separate_and_corrections_preserve_history(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['risk_level_assessed' => 'high']))->assertSessionHasNoErrors();
        $this->assertSame('active', $session->fresh()->session_status);
        $this->assertSame('low', $session->fresh()->risk_level);
        $this->assertNull($session->fresh()->end_time);
        $report = $session->report()->firstOrFail();
        $this->assertNull($report->reflection_submitted_at);
        $this->assertNotNull($report->reassessment_requested_at);
        $this->post(route('helper.reflection.submit', $session->id), ['personal_reflection' => 'I can improve my listening. I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.', 'skills_applied' => ['active_listening']])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $session->fresh()->documentation_status);
        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['session_summary' => 'Corrected summary.']))->assertSessionHasErrors('correction_reason');
        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['session_summary' => 'Corrected summary.', 'correction_reason' => 'Corrected inaccurate wording.']))->assertSessionHasNoErrors();
        $snapshot = json_decode(DB::table('session_report_revisions')->where('report_id', $report->id)->value('snapshot'), true);
        $this->assertSame('Peer support discussion.', $snapshot['session_summary']);
        $this->assertSame('I can improve my listening. I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.', $report->fresh()->personal_reflection);
    }

    public function test_reflection_can_be_submitted_before_the_summary(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);

        $this->post(route('helper.reflection.submit', $session->id), [
            'personal_reflection' => 'I listened actively and stayed present. I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.',
            'skills_applied' => ['active_listening', 'empathy'],
        ])->assertSessionHasNoErrors();

        $report = $session->report()->firstOrFail();
        $this->assertNull($report->session_summary);
        $this->assertNotNull($report->reflection_submitted_at);
        $this->assertSame('incomplete', $session->fresh()->documentation_status);

        $this->post(route('helper.session.notes.store', $session->id), $this->summary())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('completion_notice.title','Documentation submitted.');

        $this->assertSame('Peer support discussion.', $session->report()->firstOrFail()->session_summary);
        $this->assertSame('submitted', $session->fresh()->documentation_status);
        $page = $this->get(route('helper.cases'))->assertOk();
        $this->assertSame(1, substr_count($page->getContent(), 'id="completionNotice"'));
        $page->assertSee('Documentation submitted.');
        $this->get(route('helper.cases'))->assertOk()->assertDontSee('id="completionNotice"', false);
    }

    public function test_approved_results_and_follow_up_plan_are_validated(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['session_result' => 'diagnosed']))->assertSessionHasErrors('session_result');
        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['session_result' => 'needs_follow_up']))->assertSessionHasErrors('follow_up_plan');
        $this->post(route('helper.reflection.submit', $session->id), ['personal_reflection' => 'Reflection I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.'])->assertSessionHasErrors('skills_applied');
    }

    public function test_foreign_helper_cannot_access_or_modify_session_records(): void
    {
        $owner = $this->helper();
        $session = $this->supportSession($owner);
        $other = $this->helper();
        foreach (['helper.session.notes', 'helper.cases.show', 'helper.session.pre-assessment'] as $route) {
            $this->get(route($route, $session->id))->assertNotFound();
        }
        $this->post(route('helper.session.notes.store', $session->id), $this->summary())->assertNotFound();
        $this->post(route('helper.session.end', $session->id))->assertNotFound();
        $this->assertSame('active', $session->fresh()->session_status);
        $this->assertFalse(Gate::forUser($other->user)->allows('view', new SessionReport(['session_id' => $session->id])));
    }

    public function test_every_helper_route_rejects_other_roles(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => in_array('role:helper', $r->gatherMiddleware()));
        foreach (['seeker', 'moderator', 'adviser', 'professional', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            Helper::create(['user_account_id' => $user->id, 'first_name' => 'Stray', 'last_name' => 'Profile', 'email' => $user->email]);
            foreach ($routes as $route) {
                $uri = '/'.preg_replace('/\{[^}]+\}/', '999', $route->uri());
                $this->actingAs($user)->call($route->methods()[0], $uri)->assertRoleBlocked();
            }
        }
    }

    public function test_pending_chat_and_start_are_blocked_until_acceptance(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper, 'helper_assigned');
        $this->get(route('helper.session.chat', bin2hex(Crypt::encryptString((string) $session->id))))->assertRedirect(route('helper.cases'));
        $this->post(route('helper.session.start', $session->id))
            ->assertRedirect(route('helper.session.pre-assessment', $session->id))
            ->assertSessionHas('error');
        $this->withSession([\App\Services\SeekerHistoryService::seenKey($session->id) => time()]); // the Helper read the brief
        $this->post(route('helper.cases.accept', $session->id))->assertRedirect();
        $this->assertNull($session->fresh()->start_time);
        $this->post(route('helper.session.start', $session->id))->assertRedirect();
        $started = $session->fresh()->start_time;
        $this->actingAs($helper->user);
        app(SeekerWorkflowService::class)->start($helper->user, $session->fresh());
        $this->assertTrue($started->eq($session->fresh()->start_time));
        $this->assertSame(1, $helper->fresh()->current_shift_sessions);
    }

    public function test_start_marks_session_active_and_chat_opens(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper, 'helper_assigned');

        $this->withSession([\App\Services\SeekerHistoryService::seenKey($session->id) => time()]); // the Helper read the brief
        $this->post(route('helper.cases.accept', $session->id))->assertRedirect(route('helper.session.pre-assessment', $session->id));
        $this->assertSame('helper_assigned', $session->fresh()->session_status);

        $this->post(route('helper.session.start', $session->id))->assertRedirect(route('helper.session.chat', $session->id));
        $session->refresh();
        $this->assertSame('active', $session->session_status);
        $this->assertNotNull($session->start_time);

        $this->get(route('helper.session.chat', bin2hex(Crypt::encryptString((string) $session->id))))->assertOk();
    }

    public function test_recommendation_expiry_is_scheduled_and_get_is_read_only(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper, 'helper_assigned');
        $session->update(['pre_session_brief_expires_at' => now()->subMinute()]);
        $queue = QueueRequest::create(['seeker_id' => $session->seeker_id, 'request_status' => 'assigned', 'assigned_helper_id' => $helper->id, 'priority_level' => 'low']);
        $session->update(['queue_request_id' => $queue->id]);
        $this->get(route('helper.cases.show', $session->id))->assertOk();
        $this->assertSame($helper->id, $session->fresh()->helper_id);
        app(HelperWorkflowMaintenance::class)->run();
        $this->assertNull($session->fresh()->helper_id);
        $this->assertSame('expired', $session->fresh()->match_status);
        $this->assertSame('waiting', $queue->fresh()->request_status);
        $count = DB::table('notifications')->count();
        app(HelperWorkflowMaintenance::class)->run();
        $this->assertSame($count, DB::table('notifications')->count());
    }

    public function test_expired_recommendation_accept_and_decline_redirect_gracefully(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper, 'helper_assigned');
        $session->update(['pre_session_brief_expires_at' => now()->subMinute()]);

        $this->post(route('helper.cases.accept', $session->id))
            ->assertRedirect(route('helper.cases'))
            ->assertSessionHas('error');

        $session->refresh();
        $this->assertNull($session->helper_id);
        $this->assertSame('expired', $session->match_status);

        $session2 = $this->supportSession($helper, 'helper_assigned');
        $session2->update(['pre_session_brief_expires_at' => now()->subMinute()]);

        $this->post(route('helper.cases.decline', ['id' => $session2->id]), ['reason' => 'unavailable'])
            ->assertRedirect(route('helper.cases'))
            ->assertSessionHas('error');

        $this->assertNull($session2->fresh()->helper_id);
    }

    public function test_notes_and_reflection_accept_only_the_five_documented_listener_skills(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);

        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['skills_applied' => ['validation']]))
            ->assertSessionHasErrors('skills_applied.0');

        $this->post(route('helper.session.notes.store', $session->id), ['personal_reflection' => 'Reflection I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.', 'skills_applied' => ['problem_solving']])
            ->assertSessionHasErrors('skills_applied.0');

        $this->post(route('helper.reflection.submit', $session->id), ['personal_reflection' => 'Reflection I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.', 'skills_applied' => ['active_listening', 'summarizing']])
            ->assertSessionHasNoErrors();
    }

    public function test_recommendation_expiry_counts_non_response_and_notifies_moderator_and_adviser(): void
    {
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $helper = $this->helper();
        $session = $this->supportSession($helper, 'helper_assigned');
        $session->update(['pre_session_brief_expires_at' => now()->subMinute()]);
        $queue = QueueRequest::create(['seeker_id' => $session->seeker_id, 'request_status' => 'assigned', 'assigned_helper_id' => $helper->id, 'priority_level' => 'low']);
        $session->update(['queue_request_id' => $queue->id]);

        app(HelperWorkflowMaintenance::class)->run();

        $this->assertSame(1, $helper->fresh()->non_response_count);
        $this->assertFalse($helper->fresh()->is_under_review);
        $this->assertNull($session->fresh()->helper_id);
        $this->assertSame('expired', $session->fresh()->match_status);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $moderator->id, 'title' => 'Helper missed a session recommendation']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->adviser->user_account_id, 'title' => 'Your helper missed a session recommendation']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->user_account_id, 'title' => 'Missed session recommendation']);
    }

    public function test_repeated_missed_offers_do_not_restrict_eligible_helper(): void
    {
        $helper = $this->helper();

        foreach (range(1, Helper::NON_RESPONSE_LIMIT) as $i) {
            $session = $this->supportSession($helper, 'helper_assigned');
            $session->update(['pre_session_brief_expires_at' => now()->subMinute()]);
            $queue = QueueRequest::create(['seeker_id' => $session->seeker_id, 'request_status' => 'assigned', 'assigned_helper_id' => $helper->id, 'priority_level' => 'low']);
            $session->update(['queue_request_id' => $queue->id]);
            app(HelperWorkflowMaintenance::class)->run();
        }

        $helper = $helper->fresh();
        $this->assertSame(Helper::NON_RESPONSE_LIMIT, $helper->non_response_count);
        $this->assertFalse($helper->is_under_review);
        $this->assertNull($helper->review_reason);
        $this->assertTrue(app(HelperEligibilityService::class)->allows($helper));
        $this->actingAs($helper->user)->getJson(route('helper.readiness.status'))
            ->assertOk()->assertJsonPath('sidebar.availabilityLabel', 'Available')
            ->assertJsonPath('sidebar.availabilityStatus', 'available');
        $this->get(route('helper.readiness'))->assertOk()->assertSee('id="availStatus"', false)->assertSee('Available');
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $helper->adviser->user_account_id, 'title' => 'Helper placed under review']);
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $helper->user_account_id, 'title' => 'Account placed under adviser review']);
    }

    public function test_policy_migration_clears_only_missed_offer_restrictions_and_preserves_history(): void
    {
        $missed = $this->helper();
        $missed->update(['is_under_review' => true, 'review_reason' => 'Did not respond to 3 consecutive session recommendations within the 5-minute brief.', 'non_response_count' => 3]);
        $other = $this->helper();
        $other->update(['is_under_review' => true, 'review_reason' => 'Supervision concern requires Adviser review.']);
        $this->actingAs($missed->user)->getJson(route('helper.readiness.status'))
            ->assertOk()->assertJsonPath('sidebar.availabilityLabel', 'Under review');
        $migration = require database_path('migrations/2026_10_08_130000_remove_missed_offer_restrictions.php');
        $migration->up();
        $migration->up();
        $this->assertFalse($missed->fresh()->is_under_review);
        $this->assertNull($missed->fresh()->review_reason);
        $this->assertSame(3, $missed->fresh()->non_response_count);
        $this->actingAs($missed->user)->getJson(route('helper.readiness.status'))
            ->assertOk()->assertJsonPath('sidebar.availabilityLabel', 'Available')
            ->assertJsonPath('sidebar.availabilityStatus', 'available');
        $this->get(route('helper.readiness'))->assertOk()->assertSee('id="availStatus"', false)->assertSee('Available');
        $this->actingAs($other->user)->getJson(route('helper.readiness.status'))
            ->assertOk()->assertJsonPath('sidebar.availabilityLabel', 'Under review');
        $this->assertTrue($other->fresh()->is_under_review);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'helper_missed_offer_restriction_removed')->count());
        $migration->down();
        $this->assertFalse($missed->fresh()->is_under_review);
    }

    public function test_accepting_a_recommendation_resets_the_non_response_counter(): void
    {
        $helper = $this->helper();
        $helper->update(['non_response_count' => Helper::NON_RESPONSE_LIMIT - 1]);
        $session = $this->supportSession($helper, 'helper_assigned');

        $this->withSession([\App\Services\SeekerHistoryService::seenKey($session->id) => time()]); // the Helper read the brief
        $this->post(route('helper.cases.accept', $session->id))
            ->assertRedirect(route('helper.session.pre-assessment', $session->id));

        $this->assertSame(0, $helper->fresh()->non_response_count);
    }

    public function test_helper_cannot_grant_own_qualification_or_edit_competency(): void
    {
        $helper = $this->helper(false);
        $this->put(route('helper.profile.update'), ['first_name' => 'Test', 'last_name' => 'Helper', 'specializations' => 'Declared interest', 'verification_status' => 'verified', 'training_verified' => true, 'competency_level' => 5])->assertSessionHasNoErrors();
        $this->assertSame('pending', $helper->fresh()->verification_status);
        $this->assertFalse($helper->fresh()->training_verified);
        $this->assertSame('Declared interest', $helper->fresh()->declared_specializations);
        $this->assertFalse(Gate::forUser($helper->user)->allows('update', new HelperCompetencyHistory(['helper_id' => $helper->id])));
    }

    public function test_only_assigned_adviser_can_record_institutional_verification(): void
    {
        $helper = $this->helper();
        $adviser = $helper->adviser;
        $helper->update(['verification_status' => 'pending', 'training_verified' => false]);
        $data = ['currently_enrolled' => 1, 'recognized_member' => 1, 'training_completed' => 1, 'qualification_evidence' => 'Institutional roster and completed orientation reviewed.', 'verification_document' => \Illuminate\Http\UploadedFile::fake()->image('certificate.png')];
        $this->post(route('adviser.helper.verify', $helper->id), $data)->assertForbidden();
        $other = $this->helper()->adviser;
        $this->actingAs($other->user)->post(route('adviser.helper.verify', $helper->id), $data)->assertForbidden();
        $this->actingAs($adviser->user)->post(route('adviser.helper.verify', $helper->id), $data)->assertSessionHasNoErrors();
        $this->assertSame('verified', $helper->fresh()->verification_status);
        $this->assertSame($adviser->user_account_id, $helper->fresh()->verified_by);
        $this->assertTrue($helper->fresh()->training_verified);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_institutionally_verified', 'target_id' => $helper->id]);
    }

    public function test_weighted_rubric_is_persisted_once_and_helper_feedback_is_private(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $session->update(['session_status' => 'completed', 'end_time' => now()]);
        $report = SessionReport::create(['session_id' => $session->id, 'session_summary' => 'Summary', 'personal_reflection' => 'Reflection I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.']);
        $data = ['active_listening' => 5, 'empathy' => 4, 'respect_professionalism' => 3, 'ethical_practices' => 2, 'referral_accuracy' => 1, 'recommended_action' => 'mentoring', 'recommendations' => 'Review active-listening exercises.'];
        $this->actingAs($helper->adviser->user)->post(route('adviser.evaluate.store', $report->id), $data)->assertSessionHasNoErrors();
        $this->post(route('adviser.evaluate.store', $report->id), $data)->assertRedirect();
        $this->assertSame(1, $helper->competencyHistory()->count());
        $this->assertEqualsWithDelta(3.35, $helper->fresh()->competency_score, 0.001);
        $evaluation = $helper->competencyHistory()->firstOrFail();
        $this->actingAs($helper->user)->get(route('helper.competency.view', $evaluation->id))->assertOk()->assertSee('67%');
        $feedback = $report->fresh()->id;
        $record = AdviserFeedback::where('report_id', $feedback)->firstOrFail();
        $this->assertEqualsWithDelta(3.35, $record->fresh()->competency_rating, 0.001);
        $this->post(route('helper.feedback.acknowledge', $record->id))->assertRedirect();
        $this->assertNotNull($record->fresh()->acknowledged_at);
        $other = $this->helper();
        $this->get(route('helper.competency.view', $evaluation->id))->assertNotFound();
        $this->get(route('helper.feedback.view', $record->id))->assertNotFound();
        $this->post(route('helper.feedback.acknowledge', $record->id))->assertNotFound();
    }

    public function test_evaluation_defaults_to_documentation_without_conversation_consent(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $session->update(['session_status' => 'completed', 'end_time' => now()]);
        $report = SessionReport::create(['session_id' => $session->id, 'session_summary' => 'Summary', 'personal_reflection' => 'Reflection I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.']);
        Message::create(['session_id' => $session->id, 'sender_id' => $helper->user_account_id, 'sender' => 'helper', 'message_text' => 'Used grounding for anxiety.', 'transcript' => 'Used grounding for anxiety.', 'is_transcript' => true, 'sent_datetime' => now()->subMinutes(3)]);
        Message::create(['session_id' => $session->id, 'sender_id' => $session->seeker->user_account_id, 'sender' => 'seeker', 'message_text' => 'That helped me feel calmer.', 'transcript' => 'That helped me feel calmer.', 'is_transcript' => true, 'sent_datetime' => now()->subMinute()]);

        $this->actingAs($helper->adviser->user)->get(route('adviser.evaluate', $report->id))->assertOk()
            ->assertDontSee('Used grounding for anxiety.')
            ->assertDontSee('That helped me feel calmer.')
            ->assertSee($session->seeker->generated_alias);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session_documentation_viewed', 'target_id' => $report->id]);
    }

    public function test_cutoff_and_declared_conflicts_prevent_matching(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper, 'waiting');
        $session->update(['helper_id' => null]);
        $this->assertTrue(app(HelperEligibilityService::class)->allows($helper, $session));
        DB::table('helper_conflicts')->insert(['helper_id' => $helper->id, 'seeker_id' => $session->seeker_id, 'reported_by' => $helper->user_account_id, 'created_at' => now()]);
        $this->assertFalse(app(HelperEligibilityService::class)->allows($helper, $session));
        // Duty hours are customizable: the cut-off is 30 minutes before the shift's own end.
        $helper->schedules()->update(['shift_start' => '18:00:00', 'shift_end' => '23:00:00']);
        $this->travelTo(Carbon::parse('2026-09-16 22:30', 'Asia/Manila')->utc());
        $this->assertContains('Service is closed for new assignments.', app(HelperEligibilityService::class)->reasons($helper));
    }

    public function test_helper_observation_can_be_reviewed_without_reopening_closed_session(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $session->update(['session_status' => 'completed', 'end_time' => now()]);
        $this->post(route('helper.session.notes.store', $session->id), $this->summary(['risk_level_assessed' => 'moderate']))->assertSessionHasNoErrors();
        $this->assertSame('low', $session->fresh()->risk_level);
        $this->actingAs($helper->adviser->user)->post(route('adviser.screenings.review', $session), ['risk_level' => 'low', 'reason' => 'Reviewed helper observations.', 'evidence_source' => 'Session summary and adviser clarification.', 'allow_peer_support' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('low', $session->fresh()->risk_level);
        $this->assertSame('completed', $session->fresh()->session_status);
        $this->assertNotNull($session->report()->first()->reassessment_reviewed_at);
    }

    public function test_helper_cannot_export_transcripts_or_bypass_verification_via_inactive_account(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $this->get(route('chat.transcript', $session->id))->assertForbidden();
        $this->get(route('api.transcript.download', $session->id))->assertForbidden();
        $helper->user->update(['is_active' => false]);
        $this->actingAs($helper->user->fresh())->get(route('helper.dashboard'))->assertForbidden();
        $this->assertFalse(app(HelperEligibilityService::class)->allows($helper->fresh()));
    }

    public function test_duty_day_capacity_counts_only_that_date(): void
    {
        $helper = $this->helper();
        $seekerUser = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'Capacity'.$seekerUser->id, 'age' => 20, 'gender' => 'male']);
        $make = fn (string $when) => Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_status' => 'completed', 'start_time' => Carbon::parse($when, 'Asia/Manila')->utc(), 'end_time' => Carbon::parse($when, 'Asia/Manila')->addMinutes(30)->utc(), 'completion_status' => 'completed']);

        // The helper is rostered for 2026-09-16, which is the duty day, so the
        // capacity window is that whole date.
        $make('2026-09-15 10:00');
        $make('2026-09-15 18:00');
        $this->assertTrue($helper->fresh()->hasCapacity(), 'Sessions on another date must not count against the duty day.');

        $make('2026-09-16 10:00');
        $this->assertTrue($helper->fresh()->hasCapacity(), 'One session on the duty day leaves capacity.');

        $make('2026-09-16 18:00');
        $this->assertFalse($helper->fresh()->hasCapacity(), 'Two sessions on the duty day exhaust capacity.');
    }

    public function test_readiness_activates_a_helper_on_whole_day_duty_date(): void
    {
        $this->travelTo(Carbon::parse('2026-09-16 09:00', 'Asia/Manila')->utc());
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Ahead', 'last_name' => 'Helper', 'email' => $user->email, 'status' => 'offline', 'availability' => 'unavailable', 'competency_level' => 3, 'competency_risk_level' => 3]);
        $this->verifiedHelperFixture($helper);

        try {
            app(HelperReadinessService::class)->submit($user, $this->readiness());
            $this->fail('Readiness needs scheduled duty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('schedule', $e->errors());
        }
        $this->assertSame('offline', $helper->fresh()->status);

        // A duty schedule covers the whole date, so scheduling today and
        // reconciling makes the helper available before the 6:00 PM open.
        HelperSchedule::create(['helper_id' => $helper->id, 'date' => now('Asia/Manila')->toDateString(), 'created_by' => $user->id, 'is_active' => true]);
        app(HelperReadinessService::class)->submit($user, $this->readiness());
        $this->assertTrue(app(HelperWorkflowMaintenance::class)->reconcileHelperAvailability($helper->fresh()));
        $this->assertSame('available', $helper->fresh()->status, 'Scheduling the duty date flips a ready helper available.');
    }

    public function test_expired_readiness_removes_helper_from_the_available_pool(): void
    {
        $helper = $this->helper();
        $this->assertSame('available', $helper->status);

        $this->travelTo(Carbon::parse('2026-09-17 00:30', 'Asia/Manila')->utc());
        app(HelperWorkflowMaintenance::class)->run();

        $helper = $helper->fresh();
        $this->assertFalse($helper->isReady());
        $this->assertSame('offline', $helper->status, 'An unready helper must not hold a stale available status.');
        $this->assertNull($helper->available_since);
        $this->assertFalse(app(HelperEligibilityService::class)->allows($helper));
        $this->assertSame(0, app(HelperEligibilityService::class)->countAvailable(Helper::where('status', 'available')->get()));
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->user_account_id, 'title' => 'Readiness check expired']);
    }

    public function test_ending_a_session_restores_availability_only_when_still_eligible(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $helper->update(['status' => 'busy']);

        // Readiness lapses mid-session.
        $helper->getCurrentReadiness()->update(['valid_until' => now()->subHour()]);

        $this->post(route('helper.session.end', $session->id))->assertRedirect();

        $this->assertSame('completed', $session->fresh()->session_status);
        $this->assertSame('offline', $helper->fresh()->status, 'A helper whose readiness lapsed mid-session must not return to the pool.');
    }

    public function test_ending_a_session_restores_a_still_eligible_helper(): void
    {
        $helper = $this->helper();
        $session = $this->supportSession($helper);
        $helper->update(['status' => 'busy']);

        $this->post(route('helper.session.end', $session->id))->assertRedirect();

        $this->assertSame('completed', $session->fresh()->session_status);
        $this->assertSame('available', $helper->fresh()->status, 'A still-eligible helper returns to the pool after the session.');
    }

    public function test_manage_pill_and_operational_counts_reflect_current_readiness(): void
    {
        $assertPillText = function ($response, string $expected): void {
            // strip_tags treats the sidebar script's '<' operators as markup;
            // inspect the actual rendered status span rather than stripping the entire document.
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $labels = [];
            foreach ($xpath->query('//span[contains(concat(" ", normalize-space(@class), " "), " status-pill ")]') as $node) {
                $labels[] = trim($node->textContent);
            }
            $this->assertContains($expected, $labels);
        };
        $helper = $this->helper();
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $this->actingAs($moderator);

        $page = $this->get(route('moderator.manage'))->assertOk()
            ->assertSee('<span class="status-pill available">', false);
        $assertPillText($page, 'Available');
        $this->assertSame(1, app(HelperEligibilityService::class)->countAvailable(Helper::where('status', 'available')->get()));

        // The stored status is still 'available', but readiness has expired:
        // the pill and operational counts must immediately reflect it.
        $helper->getCurrentReadiness()->update(['valid_until' => now()->subHour()]);
        $this->assertSame('available', $helper->fresh()->status);
        $page = $this->get(route('moderator.manage'))->assertOk()
            ->assertSee('<span class="status-pill offline">', false)
            ->assertDontSee('<span class="status-pill available">', false);
        $assertPillText($page, 'Readiness required');
        $this->assertSame(0, app(HelperEligibilityService::class)->countAvailable(Helper::where('status', 'available')->get()));
    }
}
