<?php

namespace Tests\Feature;

use App\Events\CaseAccepted;
use App\Events\CaseDeclined;
use App\Events\NewCaseAssigned;
use App\Events\NewHelperAssigned;
use App\Events\SessionEnded;
use App\Models\Helper;
use App\Models\AdviserFeedback;
use App\Models\HelpSeekerEvaluation;
use App\Models\HelperJournalEntry;
use App\Models\Message;
use App\Models\ReadinessCheck;
use App\Models\Referral;
use App\Models\Session;
use App\Models\SessionReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class HelperModuleTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\SeekerWorkflowFixtures;

    protected User $helperUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-16 19:00','Asia/Manila')->utc());

        $this->seed(\Database\Seeders\HelperModuleSeeder::class);

        $this->helperUser = User::where('role', 'helper')->firstOrFail();
        $this->verifiedHelperFixture($this->helperUser->helper);
        foreach(User::where('role','seeker')->get() as $user) $this->consentFixture($user);
        Session::where('session_status','active')->update(['helper_accepted_at'=>now()->subMinutes(10)]);
    }

    public function test_helper_ui_fixes_metrics_grid_pagination_option_cards_and_confirm_dialog(): void
    {
        $this->actingAs($this->helperUser);

        $reports = $this->get(route('helper.reports'))->assertOk()->getContent();
        $this->assertStringContainsString('class="hf-metric-grid"', $reports);
        $this->assertSame(11, substr_count($reports, 'class="hf-metric"'));
        $this->assertStringContainsString('How these are calculated', $reports);
        $this->assertStringNotContainsString('Performance metrics and calculation notes', $reports);

        foreach (range(1, 17) as $i) {
            \App\Models\Notification::create(['user_account_id' => $this->helperUser->id, 'title' => "Update $i", 'message' => 'Body', 'notification_type' => 'system', 'status' => 'unread']);
        }
        $notifications = $this->get(route('helper.notifications'))->assertOk()->getContent();
        $this->assertStringContainsString('class="ui-pagination"', $notifications);
        $this->assertSame(1, substr_count($notifications, 'Showing '), 'One count line, not two.');
        $this->assertStringNotContainsString('dark:bg-gray-800', $notifications, 'No framework pagination that turns dark.');

        $settings = $this->get(route('helper.settings'))->assertOk()->getContent();
        $this->assertSame(5, substr_count($settings, 'class="checkbox-group checkbox-card"'));
        $this->assertStringNotContainsString('checkbox-group border border-gray-200 rounded-xl p-4', $settings);

        $modal = file_get_contents(resource_path('views/components/confirmation-modal.blade.php'));
        $this->assertStringContainsString('class="modal-head"', $modal);
        $this->assertStringContainsString('aria-describedby="modalMessage"', $modal);
        $this->assertStringContainsString('#confirmationModal .modal-icon[hidden] { display: none; }', $modal, 'An empty icon circle never shows.');
    }

    public function test_schedule_uses_philippine_date_across_utc_midnight(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-09 16:05:00', 'UTC'));
        $schedule = new \App\Models\HelperSchedule([
            'date' => '2026-09-10', 'shift_start' => '00:03', 'shift_end' => '00:10', 'is_active' => true,
        ]);
        $this->assertTrue($schedule->isOnDuty());
        $schedule->date = '2026-09-09';
        $this->assertFalse($schedule->isOnDuty());
    }

    public function test_completed_session_without_report_opens_notes(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)->firstOrFail();
        $session->update(['session_status' => 'completed']);
        $session->report()->delete();
        $this->actingAs($this->helperUser)->get(route('helper.session.notes', $session->id))
            ->assertOk()->assertSee('Session Documentation');
    }

    public function test_helper_dashboard_shows_blockers_in_one_warning_card_with_the_checklist_folded(): void
    {
        $html = $this->actingAs($this->helperUser)->get(route('helper.dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('Service metrics and calculation notes', $html);
        $blockers = app(\App\Services\HelperEligibilityService::class)->reasons($this->helperUser->helper->fresh());
        if ($blockers === []) {
            $this->assertStringNotContainsString('eligibilityTitle', $html);
        } else {
            // QA Dec 7: the reasons are shown openly (one warning card), the full checklist stays folded.
            $this->assertStringContainsString('class="card hf-blockers"', $html);
            $this->assertStringContainsString("You can't take sessions yet", $html);
            foreach ($blockers as $reason) {
                $this->assertStringContainsString(e($reason), $html);
            }
            $this->assertMatchesRegularExpression('/<details class="hf-eligibility-note"><summary>See the full checklist<\/summary>/', $html);
            $this->assertStringContainsString('eligibilityTitle', $html);
        }
    }

    public function test_skills_applied_are_tidy_selectable_chips_with_the_same_fields(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)->firstOrFail();
        $session->update(['session_status' => 'completed']);
        $session->report()->delete();
        $html = $this->actingAs($this->helperUser)->get(route('helper.session.notes', $session->id))->assertOk()->getContent();

        $this->assertSame(5, substr_count($html, 'class="skill-chip"'));
        $this->assertSame(5, substr_count($html, 'name="skills_applied[]"'));
        $this->assertStringContainsString('value="active_listening"', $html);
        $this->assertStringContainsString('class="skill-chips"', $html);
        $this->assertStringNotContainsString('skills-grid-max', $html);
    }

    public function test_waiting_queue_is_matched_without_seeker_navigation(): void
    {
        Event::fake([NewCaseAssigned::class]);
        $helper = $this->helperUser->helper;
        $this->prepareMatchingHelper($helper);
        $helper->sessions()->update(['session_status' => 'completed','start_time'=>now()->subDay()]);
        $seeker = User::where('role', 'seeker')->firstOrFail()->helpSeeker;
        $queue = \App\Models\QueueRequest::create([
            'seeker_id' => $seeker->id, 'request_status' => 'waiting',
            'priority_level' => 'low', 'preferred_session_type' => 'chat', 'request_date' => now(),
        ]);
        Session::firstOrCreate(['queue_request_id'=>$queue->id],['seeker_id'=>$seeker->id,'risk_level'=>'low','session_status'=>'waiting','created_date'=>now(),'submitted_at'=>now()]);
        app(\App\Services\HelperMatchingService::class)->matchWaitingRequests();
        $this->assertSame('assigned', $queue->fresh()->request_status);
        $count = Session::where('queue_request_id', $queue->id)->count();
        app(\App\Services\HelperMatchingService::class)->matchWaitingRequests();
        $this->assertSame($count, Session::where('queue_request_id', $queue->id)->count());
        $this->assertSame(1, $count);
    }

    public function test_helper_dashboard_renders_with_database_stats(): void
    {
        $response = $this->actingAs($this->helperUser)->get(route('helper.dashboard'));

        $response->assertOk();
        $response->assertSee('Upcoming Session')->assertDontSee('Total Sessions');
    }

    public function test_helper_sees_assigned_adviser_across_the_module(): void
    {
        $adviser = $this->helperUser->helper->adviser;
        $this->assertNotNull($adviser);

        $this->actingAs($this->helperUser)
            ->get(route('helper.dashboard'))
            ->assertOk()
            ->assertDontSee('Your Adviser')
            ->assertSee($adviser->full_name);

        $this->actingAs($this->helperUser)
            ->get(route('helper.profile'))
            ->assertOk()
            ->assertSee($adviser->full_name);

        $this->actingAs($this->helperUser)
            ->get(route('helper.calendar'))
            ->assertOk()
            ->assertSee($adviser->full_name);
    }

    public function test_sidebar_shows_supervised_by_assigning_adviser(): void
    {
        $view = $this->actingAs($this->helperUser)
            ->view('layouts.partials.helper-sidebar');

        $view->assertSee('Supervised by');
        $view->assertSee($this->helperUser->helper->adviser->full_name);
    }

    public function test_non_helper_is_blocked_from_helper_pages(): void
    {
        $seeker = User::where('role', 'seeker')->firstOrFail();

        $this->actingAs($seeker)
            ->get(route('helper.dashboard'))
            ->assertRoleBlocked();
    }

    public function test_cases_page_lists_assigned_cases_from_database(): void
    {
        $response = $this->actingAs($this->helperUser)->get(route('helper.cases'));

        $response->assertOk();
        $response->assertSee('SilentRiver21');
        $response->assertSee('All Cases');
    }

    public function test_readiness_page_renders_breathing_exercise_ui(): void
    {
        \App\Models\HelperSchedule::updateOrCreate(['helper_id'=>$this->helperUser->helper->id,'date'=>now('Asia/Manila')->toDateString()],['is_active'=>true,'created_by'=>$this->helperUser->id,'shift_start'=>null,'shift_end'=>null]);
        // A helper who isn't currently ready (no valid check) sees the form + breathing UI.
        ReadinessCheck::where('helper_id', $this->helperUser->helper->id)->delete();

        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.readiness'));

        $response->assertOk();
        $response->assertSee('id="openExerciseBtn"',false)->assertSee('Start exercise');
        $response->assertSee('exercise-modal');
        $response->assertSee('begin-lesson-btn');
        $response->assertSee('continue-btn');
        $response->assertSee('breath-circle');
    }

    public function test_readiness_page_shows_ready_confirmation_when_ready(): void
    {
        \App\Models\HelperSchedule::updateOrCreate(['helper_id'=>$this->helperUser->helper->id,'date'=>now('Asia/Manila')->toDateString()],['is_active'=>true,'created_by'=>$this->helperUser->id,'shift_start'=>null,'shift_end'=>null]);
        $helper = $this->helperUser->helper;
        ReadinessCheck::create([
            'helper_id' => $helper->id,
            'availability_status' => 'available',
            'assessment_result' => 'ready',
            'emotionally_ready' => true,
            'willing_to_listen' => true,
            'stress_level' => 'low',
            'assessment_date' => now(),
            'valid_until' => now()->addHours(4),
        ]);

        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.readiness'));

        $response->assertOk();
        $response->assertSee('You\'re all set to help', false);
        $response->assertDontSee('id="openExerciseBtn"',false);
    }

    public function test_readiness_page_refresh_param_reshows_form_when_ready(): void
    {
        \App\Models\HelperSchedule::updateOrCreate(['helper_id'=>$this->helperUser->helper->id,'date'=>now('Asia/Manila')->toDateString()],['is_active'=>true,'created_by'=>$this->helperUser->id,'shift_start'=>null,'shift_end'=>null]);
        $helper = $this->helperUser->helper;
        ReadinessCheck::create([
            'helper_id' => $helper->id,
            'availability_status' => 'available',
            'assessment_result' => 'ready',
            'emotionally_ready' => true,
            'willing_to_listen' => true,
            'stress_level' => 'low',
            'assessment_date' => now(),
            'valid_until' => now()->addHours(4),
        ]);

        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.readiness', ['refresh' => 1]));

        $response->assertOk();
        $response->assertSee('id="openExerciseBtn"',false)->assertSee('Start exercise');
        $response->assertDontSee('You\'re all set to help', false);
    }

    public function test_readiness_submission_requires_the_breathing_exercise(): void
    {
        $countBefore = \App\Models\ReadinessCheck::count();

        $this->actingAs($this->helperUser)
            ->from(route('helper.readiness'))
            ->post(route('helper.readiness.store'), [
                'emotionally_ready' => 1,
                'willing_to_listen' => 1,
                'stress_level' => 'low',
                'availability_status' => 'available',
            ])
            ->assertSessionHasErrors('exercise_completed')
            ->assertRedirect(route('helper.readiness'));

        $this->assertSame($countBefore, \App\Models\ReadinessCheck::count());
    }

    public function test_readiness_submission_after_exercise_is_stored_with_helper_id_and_exercise_status(): void
    {
        // This check is a new duty self-assessment, after the saved-check interval and without live work.
        $this->travel(30)->minutes();
        $this->helperUser->helper->sessions()->update(['session_status' => 'completed', 'start_time' => now()->subDay()]);
        \App\Models\HelperSchedule::updateOrCreate(['helper_id'=>$this->helperUser->helper->id,'date'=>now('Asia/Manila')->toDateString()],['is_active'=>true,'created_by'=>$this->helperUser->id,'shift_start'=>null,'shift_end'=>null]);
        $this->actingAs($this->helperUser)
            ->from(route('helper.readiness'))
            ->post(route('helper.readiness.store'), [
                'emotionally_ready' => 1,
                'willing_to_listen' => 1,
                'stress_level' => 'low',
                'availability_status' => 'available',
                'skills_confirmed' => \App\Services\HelperReadinessService::SKILLS,
                'exercise_completed' => 'completed',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('helper.dashboard'));

        $this->assertDatabaseHas('readiness_checks', [
            'helper_id' => $this->helperUser->helper->id,
            'assessment_result' => 'ready',
            'breathing_exercise' => 'completed',
        ]);
    }

    public function test_readiness_submission_allows_skipping_the_exercise(): void
    {
        // This check is a new duty self-assessment, after the saved-check interval and without live work.
        $this->travel(30)->minutes();
        $this->helperUser->helper->sessions()->update(['session_status' => 'completed', 'start_time' => now()->subDay()]);
        \App\Models\HelperSchedule::updateOrCreate(['helper_id'=>$this->helperUser->helper->id,'date'=>now('Asia/Manila')->toDateString()],['is_active'=>true,'created_by'=>$this->helperUser->id,'shift_start'=>null,'shift_end'=>null]);
        $this->actingAs($this->helperUser)
            ->from(route('helper.readiness'))
            ->post(route('helper.readiness.store'), [
                'emotionally_ready' => 0,
                'willing_to_listen' => 0,
                'stress_level' => 'high',
                'availability_status' => 'not_ready',
                'skills_confirmed' => \App\Services\HelperReadinessService::SKILLS,
                'exercise_completed' => 'completed',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('helper.dashboard'));

        $this->assertDatabaseHas('readiness_checks', [
            'helper_id' => $this->helperUser->helper->id,
            'assessment_result' => 'not_ready',
            'breathing_exercise' => 'completed',
        ]);
    }

    public function test_readiness_submission_marks_helper_available_when_ready(): void
    {
        // This check is a new duty self-assessment, after the saved-check interval and without live work.
        $this->travel(30)->minutes();
        $this->helperUser->helper->sessions()->update(['session_status' => 'completed', 'start_time' => now()->subDay()]);
        $this->prepareMatchingHelper($this->helperUser->helper);
        $this->helperUser->helper->sessions()->update(['session_status'=>'completed','start_time'=>now()->subDay()]);
        $this->actingAs($this->helperUser)
            ->post(route('helper.readiness.store'), [
                'emotionally_ready' => 1,
                'willing_to_listen' => 1,
                'stress_level' => 'low',
                'availability_status' => 'available',
                'skills_confirmed' => \App\Services\HelperReadinessService::SKILLS,
                'exercise_completed' => 'completed',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'available',
        ]);
    }

    public function test_readiness_submission_marks_helper_offline_when_not_ready(): void
    {
        // This check is a new duty self-assessment, after the saved-check interval and without live work.
        $this->travel(30)->minutes();
        $this->helperUser->helper->sessions()->update(['session_status' => 'completed', 'start_time' => now()->subDay()]);
        $this->prepareMatchingHelper($this->helperUser->helper);
        $this->helperUser->helper->sessions()->update(['session_status'=>'completed','start_time'=>now()->subDay()]);
        $this->actingAs($this->helperUser)
            ->post(route('helper.readiness.store'), [
                'emotionally_ready' => 0,
                'willing_to_listen' => 0,
                'stress_level' => 'high',
                'availability_status' => 'not_ready',
                'skills_confirmed' => \App\Services\HelperReadinessService::SKILLS,
                'exercise_completed' => 'completed',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'offline',
        ]);
    }

    public function test_not_ready_helper_can_still_open_dashboard(): void
    {
        // Ensure the helper has no valid readiness check (simulates not ready).
        $helper = $this->helperUser->helper;
        $helper->update(['status' => 'offline']);
        ReadinessCheck::where('helper_id', $helper->id)->delete();

        $this->actingAs($this->helperUser)
            ->get(route('helper.dashboard'))
            ->assertOk()->assertSee('Readiness')->assertSee('Availability');
    }

    public function test_ready_helper_can_access_dashboard(): void
    {
        $helper = $this->helperUser->helper;
        ReadinessCheck::create([
            'helper_id' => $helper->id,
            'availability_status' => 'available',
            'assessment_result' => 'ready',
            'emotionally_ready' => true,
            'willing_to_listen' => true,
            'stress_level' => 'low',
            'assessment_date' => now(),
            'valid_until' => now()->addHours(4),
        ]);

        $this->actingAs($this->helperUser)
            ->get(route('helper.dashboard'))
            ->assertOk();
    }

    public function test_self_help_pages_are_accessible_when_not_ready(): void
    {
        $helper = $this->helperUser->helper;
        $helper->update(['status' => 'offline']);

        $this->actingAs($this->helperUser)
            ->get(route('helper.self-help'))
            ->assertOk()
            ->assertSee('Breathing Exercise');

        $this->actingAs($this->helperUser)
            ->get(route('helper.self-help.breathing'))
            ->assertOk();

        $this->actingAs($this->helperUser)
            ->get(route('helper.self-help.grounding'))
            ->assertOk();

        $this->actingAs($this->helperUser)
            ->get(route('helper.self-help.hotlines'))
            ->assertOk();
    }

    public function test_helper_journal_entry_can_be_created_and_listed(): void
    {
        $helper = $this->helperUser->helper;
        $helper->update(['status' => 'offline']);

        $this->actingAs($this->helperUser)
            ->post(route('helper.self-help.journal.store'), [
                'content' => 'Today I felt a bit overwhelmed but took a walk.',
                'mood' => 'anxious',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('helper_journal_entries', [
            'helper_id' => $helper->id,
            'mood' => 'anxious',
        ]);
    }

    public function test_readiness_status_endpoint_returns_json(): void
    {
        $helper = $this->helperUser->helper;
        $helper->update(['status' => 'offline']);

        $this->actingAs($this->helperUser)
            ->getJson(route('helper.readiness.status'))
            ->assertOk()
            ->assertJsonStructure(['status', 'ready']);
    }

    public function test_decline_reassigns_to_the_next_available_helper_and_broadcasts_to_seeker(): void
    {
        Event::fake([CaseDeclined::class, NewCaseAssigned::class, NewHelperAssigned::class]);

        // A second, ready, available helper so the queue has someone to hand the case to.
        $backupUser = User::create([
            'name' => 'Backup Helper',
            'email' => 'backup@example.com',
            'password' => bcrypt('password'),
            'role' => 'helper',
            'email_verified_at' => now(),
        ]);

        $backupHelper = Helper::create([
            'user_account_id' => $backupUser->id,
            'first_name' => 'Backup',
            'last_name' => 'Helper',
            'email' => 'backup@example.com',
            'status' => 'available',
            'competency_level' => 3,
            'max_concurrent_sessions' => 2,
        ]);

        $this->prepareMatchingHelper($backupHelper);

        \App\Models\ReadinessCheck::create([
            'helper_id' => $backupHelper->id,
            'assessment_date' => now(),
            'valid_until' => now()->addHours(4),
            'availability_status' => 'available',
            'assessment_result' => 'ready',
            'emotionally_ready' => true,
            'willing_to_listen' => true,
            'stress_level' => 'low',
        ]);

        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'helper_assigned')
            ->firstOrFail();

        $queue=\App\Models\QueueRequest::create(['seeker_id'=>$session->seeker_id,'request_status'=>'assigned','assigned_helper_id'=>$session->helper_id,'priority_level'=>'low']);
        $session->update(['queue_request_id'=>$queue->id,'submitted_at'=>now(),'risk_level'=>'low']);
        $this->actingAs($this->helperUser)
            ->post(route('helper.cases.decline', ['id' => $session->id]), ['reason'=>'unavailable'])
            ->assertRedirect(route('helper.cases'));

        $session->refresh();

        // The case was handed straight to the backup helper, still pending their acceptance.
        $this->assertSame($backupHelper->id, $session->helper_id);
        $this->assertSame('helper_assigned', $session->session_status);

        $this->assertDatabaseHas('helpers', [
            'id' => $backupHelper->id,
            'status' => 'busy',
        ]);

        // The declining helper was freed.
        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'available',
        ]);

        // The new helper got their assignment event...
        Event::assertDispatched(NewCaseAssigned::class, function (NewCaseAssigned $event) use ($session, $backupHelper) {
            return $event->session->id === $session->id
                && $event->userId === $backupHelper->user_account_id;
        });

        // ...and the seeker was told a new helper is on the case.
        Event::assertDispatched(NewHelperAssigned::class, function (NewHelperAssigned $event) use ($session) {
            return $event->session->id === $session->id
                && $event->userId === $session->seeker->user_account_id
                && str_starts_with($event->helperName, 'Peer Helper ');
        });

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $backupHelper->user_account_id,
            'notification_type' => 'assignment',
        ]);
    }

    public function test_readiness_history_renders(): void
    {
        $this->actingAs($this->helperUser)
            ->get(route('helper.readiness.history'))
            ->assertOk();
    }

    public function test_chat_page_renders_messages_from_database(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.session.chat', ['id' => $session->id]));

        $response->assertRedirect();
        $this->assertStringNotContainsString('/session/'.$session->id.'/chat', $response->headers->get('Location'));
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Live Chat');
    }

    public function test_chat_index_route_never_returns_404(): void
    {
        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.chat'));

        $this->assertNotEquals(404, $response->getStatusCode());
    }

    public function test_legacy_session_chat_url_redirects_instead_of_404(): void
    {
        $this->actingAs($this->helperUser)
            ->get('/helper/session/chat')
            ->assertRedirect(route('helper.chat'));
    }

    public function test_chat_show_route_renders_chat_interface(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $this->actingAs($this->helperUser)
            ->get(route('helper.chat.show', ['id' => $session->id]))
            ->assertOk();
    }

    public function test_accept_case_requires_separate_start(): void
    {
        $helper=$this->helperUser->helper;
        $this->prepareMatchingHelper($helper);
        $session=$helper->sessions()->where('session_status','helper_assigned')->firstOrFail();
        $session->update(['risk_level'=>'low']);
        $helper->sessions()->where('id','!=',$session->id)->update(['session_status'=>'completed','start_time'=>now()->subDay()]);
        $this->actingAs($this->helperUser)->withSession([\App\Services\SeekerHistoryService::seenKey($session->id)=>time()])->post(route('helper.cases.accept',$session->id))->assertRedirect(route('helper.session.pre-assessment',$session->id));
        $this->assertSame('helper_assigned',$session->fresh()->session_status);
        $this->assertNotNull($session->fresh()->helper_accepted_at);
        $this->post(route('helper.session.start',$session->id))->assertRedirect(route('helper.session.chat',$session->id));
        $this->assertSame('active',$session->fresh()->session_status);
    }

    public function test_decline_case_broadcasts_case_declined_and_returns_to_queue(): void
    {
        Event::fake([CaseDeclined::class, NewCaseAssigned::class]);

        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'helper_assigned')
            ->firstOrFail();

        $this->actingAs($this->helperUser)
            ->post(route('helper.cases.decline', ['id' => $session->id]), ['reason'=>'unavailable'])
            ->assertRedirect(route('helper.cases'));

        Event::assertDispatched(CaseDeclined::class, function (CaseDeclined $event) use ($session) {
            return $event->session->id === $session->id;
        });

        // Released back to the queue, helper is free again
        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'helper_id' => null,
            'session_status' => 'waiting',
        ]);

        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'available',
        ]);
    }

    public function test_matching_assigns_available_helper_and_broadcasts_new_case_assigned(): void
    {
        Event::fake([NewCaseAssigned::class]);

        $this->prepareMatchingHelper($this->helperUser->helper);
        $this->helperUser->helper->sessions()->update(['session_status' => 'completed','start_time'=>now()->subDay()]);
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'preferences_set',
            'completion_status' => 'pending',
            'created_date' => now(),
        ]);

        $queue=\App\Models\QueueRequest::create(['seeker_id' => $seeker->id, 'request_status' => 'waiting', 'priority_level' => 'low', 'preferred_session_type' => 'chat']);
        $session->update(['queue_request_id'=>$queue->id,'submitted_at'=>now()]);
        app(\App\Services\HelperMatchingService::class)->matchWaitingRequests();

        session([
            'screening_data' => ['concern_id' => $session->concern_id, 'description' => 'Test request.', 'urgency' => 'low', 'safety_check' => 'no'],
            'preferences_data' => ['support_mode' => 'chat', 'preferred_language' => 'English', 'additional_notes' => null],
            'risk_level' => 'low',
            'session_id' => $session->id,
        ]);

        $this->actingAs($seekerUser)
            ->get(route('request.matching'));

        Event::assertDispatched(NewCaseAssigned::class, function (NewCaseAssigned $event) use ($session) {
            return $event->session->id === $session->id;
        });

        $session->refresh();
        $this->assertNotNull($session->helper_id);
        $this->assertSame('helper_assigned', $session->session_status);

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $session->helper->user_account_id,
            'notification_type' => 'assignment',
        ]);
    }

    public function test_matching_skips_helpers_without_a_ready_readiness_check(): void
    {
        // A helper who is "available" but has NEVER passed a readiness check
        // must not be matchable — only the seeded ready helper can be picked.
        $unreadyUser = User::create([
            'name' => 'Unready Helper',
            'email' => 'unready@example.com',
            'password' => bcrypt('password'),
            'role' => 'helper',
            'email_verified_at' => now(),
        ]);
        $unreadyHelper = Helper::create([
            'user_account_id' => $unreadyUser->id,
            'first_name' => 'Unready',
            'last_name' => 'Helper',
            'email' => 'unready@example.com',
            'status' => 'available',
            'competency_level' => 2,
            'max_concurrent_sessions' => 2,
        ]);

        $this->prepareMatchingHelper($this->helperUser->helper);
        $this->helperUser->helper->sessions()->update(['session_status' => 'completed','start_time'=>now()->subDay()]);
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'preferences_set',
            'completion_status' => 'pending',
            'created_date' => now(),
        ]);

        $queue=\App\Models\QueueRequest::create(['seeker_id' => $seeker->id, 'request_status' => 'waiting', 'priority_level' => 'low', 'preferred_session_type' => 'chat']);
        $session->update(['queue_request_id'=>$queue->id,'submitted_at'=>now()]);
        app(\App\Services\HelperMatchingService::class)->matchWaitingRequests();

        session([
            'screening_data' => ['concern_id' => $session->concern_id, 'description' => 'Test request.', 'urgency' => 'low', 'safety_check' => 'no'],
            'preferences_data' => ['support_mode' => 'chat', 'preferred_language' => 'English', 'additional_notes' => null],
            'risk_level' => 'low',
            'session_id' => $session->id,
        ]);

        $this->actingAs($seekerUser)
            ->get(route('request.matching'));

        $session->refresh();
        $this->assertNotNull($session->helper_id);
        $this->assertNotSame($unreadyHelper->id, $session->helper_id);
        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'helper_id' => $this->helperUser->helper->id,
        ]);
    }

    public function test_matching_skips_helpers_with_expired_readiness_check(): void
    {
        $expiredUser = User::create([
            'name' => 'Expired Helper',
            'email' => 'expired@example.com',
            'password' => bcrypt('password'),
            'role' => 'helper',
            'email_verified_at' => now(),
        ]);

        $expiredHelper = Helper::create([
            'user_account_id' => $expiredUser->id,
            'first_name' => 'Expired',
            'last_name' => 'Helper',
            'email' => 'expired@example.com',
            'status' => 'available',
            'competency_level' => 2,
            'max_concurrent_sessions' => 2,
        ]);

        ReadinessCheck::create([
            'helper_id' => $expiredHelper->id,
            'assessment_date' => now()->subHours(5),
            'valid_until' => now()->subHour(),
            'availability_status' => 'available',
            'assessment_result' => 'ready',
            'emotionally_ready' => true,
            'willing_to_listen' => true,
            'stress_level' => 'low',
        ]);

        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $session = Session::create([
            'seeker_id' => $seekerUser->helpSeeker->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'preferences_set',
            'completion_status' => 'pending',
            'created_date' => now(),
        ]);

        session(['session_id' => $session->id, 'risk_level' => 'low']);

        $this->actingAs($seekerUser)->get(route('request.matching'));

        $session->refresh();
        $this->assertNotSame($expiredHelper->id, $session->helper_id);
    }

    public function test_availability_requires_current_ready_assessment(): void
    {
        $helper = $this->helperUser->helper;
        $helper->latestReadiness->update(['valid_until' => now()->subMinute()]);
        $helper->update(['status' => 'offline']);

        $this->actingAs($this->helperUser)
            ->from(route('helper.availability'))
            ->post(route('helper.availability.update'), ['status' => 'available'])
            ->assertRedirect(route('helper.readiness'));

        $this->assertDatabaseMissing('helpers', [
            'id' => $helper->id,
            'status' => 'available',
        ]);
    }

    public function test_seeker_resumes_pending_request_after_login(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;
        Session::where('seeker_id',$seeker->id)->where('session_status','active')->update(['session_status'=>'completed','end_time'=>now()]);

        // A pending request exists in the database, but the PHP session
        // has no flash data — exactly what a logged-out seeker sees.
        Session::create([
            'seeker_id' => $seeker->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'preferences_set',
            'completion_status' => 'pending',
            'created_date' => now(),
        ]);

        $this->actingAs($seekerUser)
            ->get(route('request.screening'))
            ->assertRedirect(route('request.matching'));
    }

    public function test_matching_page_shows_waiting_for_acceptance_state(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;
        Session::where('seeker_id',$seeker->id)->where('session_status','active')->update(['session_status'=>'completed','end_time'=>now()]);

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'helper_id' => $this->helperUser->helper->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'helper_assigned',
            'completion_status' => 'pending',
            'created_date' => now(),
        ]);

        session(['session_id' => $session->id]);

        $response = $this->actingAs($seekerUser)
            ->get(route('request.matching'));

        $response->assertOk();
        $response->assertSee('Waiting for helper acceptance');
        $response->assertSee($this->helperUser->helper->public_alias);
        $response->assertDontSee($this->helperUser->helper->full_name);
    }

    public function test_matching_page_opens_chat_when_session_is_active(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'helper_id' => $this->helperUser->helper->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'active',
            'completion_status' => 'pending',
            'created_date' => now(),
            'start_time' => now(),
            'helper_accepted_at' => now(),
        ]);

        session(['session_id' => $session->id]);

        $response = $this->actingAs($seekerUser)
            ->get(route('request.matching'));

        // The waiting page forwards straight to chat once the session is active.
        $response->assertRedirect(route('session.chat', ['session_id' => $session->id]));
    }

    public function test_seeker_chat_page_renders_premium_chat_interface(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'helper_id' => $this->helperUser->helper->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'active',
            'completion_status' => 'pending',
            'created_date' => now(),
            'start_time' => now(),
            'helper_accepted_at' => now(),
        ]);

        session(['session_id' => $session->id]);

        $response = $this->actingAs($seekerUser)
            ->get(route('session.chat'));

        $response->assertOk();
        $response->assertSee('Chat with');
        $response->assertSee('id="chatMessages"', false);
        $response->assertSee('id="sendButton"', false);
        $response->assertSee('id="typingIndicator"', false);
    }

    public function test_helper_can_send_a_message_and_it_is_stored(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $this->actingAs($this->helperUser)
            ->postJson(route('helper.session.chat.send', ['id' => $session->id]), [
                'message' => 'A message from the helper test.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('messages', [
            'session_id' => $session->id,
            'sender' => 'helper',
            'message_text' => 'A message from the helper test.',
        ]);
    }

    public function test_voice_endpoints_are_unavailable_without_creating_call_logs(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $this->actingAs($this->helperUser)
            ->get(route('helper.session.voice', ['id' => $session->id]))
            ->assertStatus(503);

        $this->actingAs($this->helperUser)
            ->post(route('helper.session.voice.start', ['id' => $session->id]))
            ->assertStatus(503);

        $this->actingAs($this->helperUser)
            ->post(route('helper.session.voice.end', ['id' => $session->id]))
            ->assertStatus(503);

        $this->assertDatabaseMissing('call_logs', ['session_id' => $session->id]);
    }

    public function test_saved_session_notes_have_one_success_notice(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)->firstOrFail();
        $session->update(['session_status' => 'completed']);
        $session->report()->delete();
        $url = route('helper.session.notes', $session->id);
        $response = $this->actingAs($this->helperUser)->from($url)
            ->followingRedirects()->post(route('helper.session.notes.store', $session->id), [
                'session_summary' => 'Discussed grounding techniques.',
                'observations' => 'Seeker felt calmer. They spoke more openly as the session went on.',
                'actions_taken' => 'Listened and shared resources.',
                'session_result' => 'stable',
            ])->assertOk();

        $this->assertDatabaseHas('session_reports', ['session_id' => $session->id, 'session_summary' => 'Discussed grounding techniques.']);
        $this->assertSame(1, substr_count($response->getContent(), 'Session notes saved successfully.'));
        $response->assertDontSee('id="workflowNotice"', false);
    }

    public function test_journal_success_notice_is_not_repeated_by_child_view_or_popup(): void
    {
        $response = $this->actingAs($this->helperUser)->withSession(['success' => 'Journal saved notice'])
            ->get(route('helper.self-help.journal'))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'Journal saved notice'));
        $response->assertDontSee('id="workflowNotice"', false);
    }

    public function test_session_notes_can_be_stored_in_database(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $this->actingAs($this->helperUser)
            ->post(route('helper.session.notes.store', ['id' => $session->id]), [
                'help_seeker_condition' => 'Anxious but cooperative.',
                'session_summary' => 'We discussed grounding techniques.',
                'observations' => 'Seeker sounded calmer after grounding. They spoke more openly as the session went on.',
                'actions_taken' => 'Used validation and box breathing.',
                'risk_level_assessed' => 'moderate',
                'personal_reflection' => 'Went well. I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.',
                'skills_applied' => ['active_listening', 'summarizing'],
                'session_result'=>'stable',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('session_reports', [
            'session_id' => $session->id,
            'session_summary' => 'We discussed grounding techniques.',
            'observations' => 'Seeker sounded calmer after grounding. They spoke more openly as the session went on.',
            'actions_taken' => 'Used validation and box breathing.',
            'risk_level_assessed' => 'moderate',
        ]);

        $this->assertSame('active',$session->fresh()->session_status);
        $this->assertNull($session->fresh()->end_time);
    }

    public function test_two_completed_sessions_exhaust_shift_capacity_until_next_day(): void
    {
        $helper=$this->helperUser->helper;
        $helper->sessions()->update(['session_status'=>'completed','start_time'=>now()->subDay()]);
        $seeker=User::where('role','seeker')->firstOrFail()->helpSeeker;
        foreach(range(1,2) as $i) Session::create(['seeker_id'=>$seeker->id,'helper_id'=>$helper->id,'session_status'=>'completed','start_time'=>now()->subMinutes(60*$i),'end_time'=>now(),'completion_status'=>'completed']);
        $this->assertFalse($helper->fresh()->hasCapacity());
        $this->travel(1)->days();
        $this->assertTrue($helper->fresh()->hasCapacity());
    }

    public function test_late_documentation_is_flagged_after_24_hours(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $session->update(['end_time' => now()->subHours(25)]);

        $this->actingAs($this->helperUser)
            ->post(route('helper.session.notes.store', ['id' => $session->id]), [
                'session_summary' => 'Late documentation after the session ended.',
                'observations' => 'Late observation. They spoke more openly as the session went on.',
                'actions_taken' => 'Late action.',
                'session_result'=>'stable',
                'personal_reflection' => 'I will follow up promptly and document earlier next time. I stayed calm, summarised their worries before advising, and next time I will ask open questions earlier.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('session_reports', [
            'session_id' => $session->id,
            'documentation_late' => true,
        ]);
    }

    public function test_ending_session_over_90_minutes_writes_audit_log(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $session->update(['start_time' => now()->subMinutes(95)]);

        $this->actingAs($this->helperUser)
            ->post(route('helper.session.end', ['id' => $session->id]))
            ->assertRedirect(route('helper.session.notes', ['id' => $session->id]));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'session_duration_limit_exceeded',
            'module' => 'helper',
        ]);
    }

    public function test_end_session_completes_the_session(): void
    {
        Event::fake([SessionEnded::class]);

        $session = Session::with('seeker')
            ->where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $this->actingAs($this->helperUser)
            ->post(route('helper.session.end', ['id' => $session->id]))
            ->assertRedirect(route('helper.session.notes', ['id' => $session->id]));

        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'session_status' => 'completed',
            'completion_status' => 'completed',
        ]);

        // The seeker must be told the session ended so they can evaluate.
        Event::assertDispatched(SessionEnded::class, function (SessionEnded $event) use ($session) {
            return $event->session->id === $session->id && $event->endedBy === 'helper';
        });

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $session->seeker->user_account_id,
            'notification_type' => 'evaluation',
        ]);

        // The helper must be freed so they can take new cases.
        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'available',
        ]);
    }

    public function test_seeker_ending_session_broadcasts_to_helper_and_frees_helper(): void
    {
        Event::fake([SessionEnded::class]);

        $session = Session::with('seeker')
            ->where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $seekerUser = User::where('role', 'seeker')->firstOrFail();

        session(['session_id' => $session->id]);

        $this->actingAs($seekerUser)
            ->post(route('session.end'))
            ->assertRedirect(route('session.evaluation', ['session_id'=>$session->id]));

        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'session_status' => 'completed',
            'completion_status' => 'completed',
        ]);

        Event::assertDispatched(SessionEnded::class, function (SessionEnded $event) use ($session) {
            return $event->session->id === $session->id && $event->endedBy === 'seeker';
        });

        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'available',
        ]);

        // The seeker lands on the evaluation page with the session still in scope.
        $this->actingAs($seekerUser)
            ->get(route('session.evaluation', ['session_id'=>$session->id]))
            ->assertOk()
            ->assertSee('Post-Session Evaluation');
    }

    public function test_stale_pending_requests_are_cancelled_by_scheduler_not_dashboard(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $seeker = $seekerUser->helpSeeker;

        // A pending request abandoned >24h ago — the phantom "pending request".
        $stale = Session::create([
            'seeker_id' => $seeker->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'waiting',
            'completion_status' => 'pending',
            'created_date' => now()->subDays(2),
        ]);

        $this->actingAs($seekerUser)
            ->get(route('seeker.dashboard'))
            ->assertOk();

        $stale->refresh();
        $this->artisan('sessions:mark-abandoned')->assertSuccessful();
        $stale->refresh();
        $this->assertSame('cancelled', $stale->session_status);
        $this->assertSame('cancelled', $stale->completion_status);

        // The dashboard must no longer show the stale request as pending.
        $this->assertDatabaseMissing('counseling_sessions', [
            'id' => $stale->id,
            'session_status' => 'waiting',
        ]);
    }

    public function test_seeker_chat_redirects_to_evaluation_when_session_already_ended(): void
    {
        $session = Session::with('seeker')
            ->where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $session->update([
            'session_status' => 'completed',
            'completion_status' => 'completed',
            'end_time' => now(),
        ]);

        $seekerUser = User::where('role', 'seeker')->firstOrFail();

        session(['session_id' => $session->id]);

        $this->actingAs($seekerUser)
            ->get(route('session.chat', ['session_id'=>$session->id]))
            ->assertRedirect(route('session.evaluation', ['session_id'=>$session->id]));
    }

    public function test_helper_chat_redirects_to_notes_when_session_already_ended(): void
    {
        $session = Session::where('helper_id', $this->helperUser->helper->id)
            ->where('session_status', 'active')
            ->firstOrFail();

        $session->update([
            'session_status' => 'completed',
            'completion_status' => 'completed',
            'end_time' => now(),
        ]);

        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.session.chat', ['id' => $session->id]));
        $response->assertRedirect();
        $this->get($response->headers->get('Location'))
            ->assertRedirect(route('helper.session.notes', ['id' => $session->id]));
    }

    public function test_evaluation_completion_marks_session_completed_and_frees_helper(): void
    {
        Event::fake([SessionEnded::class]);

        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $session = $this->makeActiveSession();
        $this->actingAs($seekerUser)->post(route('session.end'));
        $session->refresh();

        $this->actingAs($seekerUser)
            ->post(route('session.evaluation.process'), $this->validEvaluationPayload())
            ->assertRedirect(route('seeker.dashboard'))->assertSessionHas('completion_notice.title','Thank you!');

        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'session_status' => 'evaluated',
            'completion_status' => 'completed',
        ]);

        $this->assertDatabaseHas('help_seeker_evaluations', [
            'session_id' => $session->id,
            'overall_score' => 10,
        ]);
    }

    public function test_calendar_renders(): void
    {
        $this->actingAs($this->helperUser)
            ->get(route('helper.calendar'))
            ->assertOk();
    }

    public function test_competency_page_renders_saved_evaluations(): void
    {
        $response = $this->actingAs($this->helperUser)
            ->get(route('helper.competency'));

        $response->assertOk();
        $response->assertSee('Skill Breakdown');
    }

    public function test_competency_detail_and_feedback_pages_render(): void
    {
        $history = $this->helperUser->helper->latestCompetency;

        $this->actingAs($this->helperUser)
            ->get(route('helper.competency.view', ['id' => $history->id]))
            ->assertOk()
            ->assertSee('Overall Score');

        $report = SessionReport::firstOrFail();
        $feedback = AdviserFeedback::create([
            'report_id' => $report->id,
            'adviser_id' => \App\Models\Adviser::first()->id,
            'status' => 'reviewed',
            'feedback_text' => 'Strong active listening.',
            'competency_rating' => 5,
            'competency_level' => 'advanced',
            'training_recommendation' => 'Continue reflective practice.',
            'created_date' => now(),
        ]);

        $this->actingAs($this->helperUser)
            ->get(route('helper.feedback'))
            ->assertOk()
            ->assertSee('Adviser Feedback')
            ->assertSee('Help-Seeker Feedback');

        $this->actingAs($this->helperUser)
            ->get(route('helper.feedback.view', ['id' => $feedback->id]))
            ->assertOk()
            ->assertSee('Strong active listening.');
    }

    public function test_resources_page_renders_from_database(): void
    {
        $this->actingAs($this->helperUser)
            ->get(route('helper.resources'))
            ->assertOk();
    }

    public function test_notifications_page_renders_and_can_mark_read(): void
    {
        $this->actingAs($this->helperUser)
            ->get(route('helper.notifications'))
            ->assertOk();

        $unread = \App\Models\Notification::where('user_account_id', $this->helperUser->id)
            ->where('status', 'unread')
            ->first();

        $this->actingAs($this->helperUser)
            ->post(route('helper.notifications.read', ['id' => $unread->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'id' => $unread->id,
            'status' => 'read',
        ]);
    }

    public function test_profile_page_renders_and_updates(): void
    {
        $this->actingAs($this->helperUser)
            ->get(route('helper.profile'))
            ->assertOk();

        $this->actingAs($this->helperUser)
            ->put(route('helper.profile.update'), [
                'first_name' => 'Helper',
                'last_name' => 'Updated',
                'bio' => 'A short bio.',
                'preferred_language' => 'Filipino',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'last_name' => 'Updated',
            'bio' => 'A short bio.',
        ]);
    }

    public function test_settings_page_renders_and_updates(): void
    {
        $this->actingAs($this->helperUser)
            ->get(route('helper.settings'))
            ->assertOk();

        $this->actingAs($this->helperUser)
            ->put(route('helper.settings.update'), [
                'font_size' => 'large',
                'email_notifications' => 0,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $this->helperUser->id,
            'font_size' => 'large',
        ]);
    }

    public function test_sidebar_partials_render(): void
    {
        $view = $this->actingAs($this->helperUser)
            ->view('layouts.partials.helper-sidebar');

        $view->assertSee('COMPASS');
        $view->assertSee('Assigned Cases');
        $view->assertSee('Log out');
    }

    // ─────────────────────────────────────────────────────────────
    // POST-SESSION EVALUATION FLOW
    // ─────────────────────────────────────────────────────────────

    private function makeActiveSession(): Session
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $helper = $this->helperUser->helper;

        $session = Session::create([
            'seeker_id' => $seekerUser->helpSeeker->id,
            'helper_id' => $helper->id,
            'concern_id' => \App\Models\ConcernCategory::first()->id,
            'risk_level' => 'low',
            'session_type' => 'chat',
            'session_status' => 'active',
            'completion_status' => 'pending',
            'start_time' => now()->subMinutes(12),
            'helper_accepted_at' => now()->subMinutes(12),
            'created_date' => now(),
        ]);

        $helper->update(['status' => 'busy']);
        session(['session_id' => $session->id]);

        return $session;
    }

    private function validEvaluationPayload(): array
    {
        return [
            'session_id' => Session::latest('id')->value('id'),
            'helpfulness_score' => 'Very Helpful', 'comfort_score' => 'Very Comfortable', 'feeling_after_score' => 'Better',
            'understood_score' => 'Yes', 'reuse_score' => 'Yes',
            'comments' => 'The session really helped me calm down.',
        ];
    }

    public function test_evaluation_submission_redirects_to_thank_you_and_completes_the_session(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $session = $this->makeActiveSession();
        $this->actingAs($seekerUser)->post(route('session.end'));
        $session->refresh();

        $this->actingAs($seekerUser)
            ->post(route('session.evaluation.process'), $this->validEvaluationPayload())
            ->assertRedirect(route('seeker.dashboard'))->assertSessionHas('completion_notice.title','Thank you!');

        $this->assertDatabaseHas('help_seeker_evaluations', [
            'session_id' => $session->id,
            'overall_score' => 10,
        ]);

        // The session must be marked evaluated so the dashboard stops
        // showing the "End & Evaluate" card (this was the evaluation loop).
        $session->refresh();
        $this->assertSame('evaluated', $session->session_status);
        $this->assertSame('completed', $session->completion_status);

        // The helper is not freed by the evaluation: the seeder leaves them
        // with two more open assignments, so they must stay engaged rather
        // than being force-marked available by the session bookkeeping.
        $this->assertDatabaseHas('helpers', [
            'id' => $this->helperUser->helper->id,
            'status' => 'busy',
        ]);
    }

    public function test_evaluation_page_redirects_active_session_to_chat(): void
    {
        // Simulate a seeker who opened the evaluation link after a refresh
        // (no session_id in the PHP session) — the controller must fall back
        // to the latest active session in the database.
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $this->makeActiveSession();

        $this->actingAs($seekerUser)
            ->get(route('session.evaluation'))
            ->assertRedirect(route('session.chat'));
    }

    public function test_thank_you_page_renders(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();

        $this->actingAs($seekerUser)
            ->get(route('session.thank-you'))
            ->assertOk()
            ->assertSee('Thank You')
            ->assertSee('Go to Dashboard');
    }

    public function test_already_evaluated_session_redirects_to_request_details(): void
    {
        $seekerUser = User::where('role', 'seeker')->firstOrFail();
        $session = $this->makeActiveSession();
        $session->update(['session_status' => 'evaluated']);

        \App\Models\HelpSeekerEvaluation::create([
            'session_id' => $session->id,
            'overall_score' => 4,
            'helpfulness_score' => 4,
            'comfort_score' => 4,
            'feeling_after_score' => 4,
            'understood_score' => 1,
            'reuse_score' => 1,
        ]);

        $this->actingAs($seekerUser)
            ->withSession(['session_id' => $session->id])
            ->from(route('session.evaluation'))
            ->get(route('session.evaluation', ['session_id'=>$session->id]))
            ->assertRedirect(route('seeker.requests.show', $session));
    }

    // ─────────────────────────────────────────────────────────────
    // EMERGENCY FLAG + REFERRAL
    // ─────────────────────────────────────────────────────────────

    public function test_helper_can_flag_an_emergency(): void
    {
        $session = $this->makeActiveSession();
        $this->conversationFixture($session);

        $this->actingAs($this->helperUser)
            ->from(route('helper.session.chat', ['id' => $session->id]))
            ->post(route('helper.session.emergency', ['id' => $session->id]), [
                'description' => 'Seeker expressed immediate risk of self-harm.',
                'immediate_action' => 'Kept the seeker talking and asked about their location.',
            ])
            ->assertRedirect(route('helper.session.chat', ['id' => $session->id]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('incident_reports', [
            'session_id' => $session->id,
            'risk_level' => 'emergency',
            'incident_category' => 'emergency_flag',
            'status' => 'open',
        ]);

        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'risk_level' => 'low',
            'escalation_required'=>true,
        ]);

        // The adviser must be notified so they can follow up.
        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $this->helperUser->helper->adviser->user_account_id,
            'notification_type' => 'emergency',
        ]);
    }

    public function test_helper_can_recommend_a_referral(): void
    {
        $session = $this->makeActiveSession();
        $this->conversationFixture($session);
        $seekerUser = User::where('role', 'seeker')->firstOrFail();

        $this->actingAs($this->helperUser)
            ->from(route('helper.session.chat', ['id' => $session->id]))
            ->post(route('helper.session.referral.consent', ['id' => $session->id]), [
                'summary' => 'Seeker may benefit from professional counseling for grief.',
            ])
            ->assertRedirect(route('helper.session.chat', ['id' => $session->id]))
            ->assertSessionHas('success');

        $referral = Referral::where('session_id', $session->id)->firstOrFail();
        $this->assertSame(Referral::STATUS_PENDING_ADVISER, $referral->status);
        $this->assertFalse($referral->help_seeker_consent);
        $this->actingAs($seekerUser)->postJson(route('referrals.consent-request',$referral),['accepted'=>true])->assertStatus(409);
        $this->actingAs($this->helperUser->helper->adviser->user)->postJson(route('referrals.review',$referral),['approved'=>true,'notes'=>'Reviewed grief support recommendation.'])->assertOk();
        $this->actingAs($seekerUser)->postJson(route('referrals.consent-request',$referral),['accepted'=>true])->assertOk();
        $this->assertNull($referral->fresh()->professional_id);

        $this->assertDatabaseHas('notifications', [
            'user_account_id' => $this->helperUser->helper->adviser->user_account_id,
            'notification_type' => 'referral',
        ]);

        $this->actingAs($this->helperUser)
            ->get(route('helper.referral.status', ['id' => $referral->id]))
            ->assertOk()
            ->assertSee('Referral Status');
    }
    private function prepareMatchingHelper(Helper $helper): void
    {
        $this->verifiedHelperFixture($helper);
        $helper->update(['availability' => 'available', 'status' => 'available']);
        \App\Models\HelperSchedule::updateOrCreate(['helper_id' => $helper->id, 'date' => now(config('app.schedule_timezone'))->startOfDay()], [
            'shift_start' => '00:00:00', 'shift_end' => '23:59:59', 'is_active' => true,
            'created_by' => $helper->user_account_id,
        ]);
    }

}
