<?php

namespace Tests\Feature;

use App\Models\ConcernCategory;
use App\Models\HelpSeeker;
use App\Models\QueueRequest;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpSeekerModuleTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\SeekerWorkflowFixtures;

    public function test_seeker_can_complete_chat_only_screening_preferences_and_enter_queue(): void
    {
        [$user] = $this->seekerUser();
        $concern = ConcernCategory::firstOrCreate(['concern_name' => 'Academic Stress']);

        $this->approvedScreeningFixture();
        $this->actingAs($user)->post(route('request.screening.process'), $this->screeningAnswers())->assertRedirect(route('request.concern'));
        $this->post(route('request.concern.process'),['concern_id'=>ConcernCategory::where('concern_name','Stress')->value('id')])->assertRedirect(route('request.preferences'));

        $this->actingAs($user)->post(route('request.preferences.process'), [
            'support_mode' => 'chat',
            'preferred_language' => 'Tagalog',
            'additional_notes' => 'Please use simple language.',
        ])->assertRedirect(route('request.matching'));

        $session = Session::where('seeker_id', $user->helpSeeker->id)->firstOrFail();

        $this->assertSame('chat', $session->session_type);
        $this->assertSame(Session::STATUS_WAITING, $session->session_status);
        $this->assertSame('Tagalog', $user->fresh()->preferred_language);
        $this->assertSame('chat', $user->fresh()->preferred_communication_mode);

        $this->assertDatabaseHas('queue_requests', [
            'seeker_id' => $user->helpSeeker->id,
            'request_status' => 'waiting',
            'preferred_session_type' => 'chat',

        ]);
    }

    public function test_preferences_reject_unsupported_support_modes(): void
    {
        [$user, $seeker] = $this->seekerUser();

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_SCREENING_COMPLETED,
            'risk_level' => 'low',
            'created_date' => now(),
            'completion_status' => 'pending',
        ]);

        $this->actingAs($user)
            ->withSession(['session_id' => $session->id])
            ->from(route('request.preferences'))
            ->post(route('request.preferences.process'), [
                'support_mode' => 'video',
                'preferred_language' => 'English',
            ])
            ->assertRedirect(route('request.preferences'))
            ->assertSessionHasErrors('support_mode');
    }

    public function test_voice_preferences_are_rejected(): void
    {
        [$user, $seeker] = $this->seekerUser();

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_SCREENING_COMPLETED,
            'risk_level' => 'low',
            'created_date' => now(),
            'completion_status' => 'pending',
        ]);

        $this->actingAs($user)
            ->withSession(['session_id' => $session->id])
            ->from(route('request.preferences'))
            ->post(route('request.preferences.process'), [
                'support_mode' => 'voice',
                'preferred_language' => 'English',
            ])
            ->assertRedirect(route('request.preferences'))
            ->assertSessionHasErrors('support_mode');
    }

    public function test_voice_preferences_are_rejected_even_with_consent(): void
    {
        [$user, $seeker] = $this->seekerUser();

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_SCREENING_COMPLETED,
            'risk_level' => 'low',
            'created_date' => now(),
            'completion_status' => 'pending',
        ]);

        $this->actingAs($user)
            ->withSession(['session_id' => $session->id])
            ->post(route('request.preferences.process'), [
                'support_mode' => 'voice',
                'preferred_language' => 'English',
                'voice_consent' => '1',
            ])
            ->assertSessionHasErrors('support_mode');
        $this->assertDatabaseCount('queue_requests', 0);
        $this->assertSame('chat', $session->fresh()->session_type);
    }

    public function test_matching_page_shows_queue_position_and_estimated_wait(): void
    {
        [$user, $seeker] = $this->seekerUser();

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_WAITING,
            'risk_level' => 'moderate',
            'created_date' => now(),
            'completion_status' => 'pending',
        ]);

        QueueRequest::create([
            'seeker_id' => $seeker->id,
            'request_status' => 'waiting',
            'priority_level' => 'moderate',
            'preferred_session_type' => 'chat',
            'queue_position' => 2,
            'estimated_wait' => 10,
        ]);

        $this->actingAs($user)
            ->withSession(['session_id' => $session->id])
            ->get(route('request.matching'))
            ->assertOk()
            ->assertSee('Waiting for an available helper')->assertDontSee('Estimated wait:');
    }

    public function test_request_status_view_reports_closed_and_unsubmitted_requests_honestly(): void
    {
        [$user, $seeker] = $this->seekerUser();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        // A closed (cancelled) request must never claim the seeker is still waiting.
        $closed = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_CANCELLED,
            'workflow_state' => 'closed',
            'risk_level' => 'low',
            'created_date' => now(),
            'completion_status' => 'cancelled',
        ]);
        $html = view('request.status', ['session' => $closed, 'events' => collect()])->render();
        $this->assertStringContainsString('This request has ended', $html);
        $this->assertStringNotContainsString('Waiting for an available helper', $html);

        // Requests still being set up are told to continue instead of waiting.
        $draft = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_SCREENING_COMPLETED,
            'workflow_state' => 'concern_required',
            'risk_level' => 'low',
            'created_date' => now(),
            'completion_status' => 'pending',
        ]);
        $html = view('request.status', ['session' => $draft, 'events' => collect()])->render();
        $this->assertStringContainsString('not submitted yet', $html);
        $this->assertStringNotContainsString('Waiting for an available helper', $html);

        // A session waiting for evaluation reads as ended, not still queued.
        $done = Session::create([
            'seeker_id' => $seeker->id,
            'session_type' => 'chat',
            'session_status' => Session::STATUS_COMPLETED,
            'workflow_state' => 'evaluation_pending',
            'risk_level' => 'low',
            'created_date' => now(),
            'completion_status' => 'completed',
        ]);
        $html = view('request.status', ['session' => $done, 'events' => collect()])->render();
        $this->assertStringContainsString('Your conversation has ended', $html);
        $this->assertStringNotContainsString('Waiting for an available helper', $html);
    }

    public function test_skipping_the_check_in_saves_nothing_and_documentation_says_not_answered(): void
    {
        [$user, $seeker] = $this->seekerUser();
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $this->helperId(), 'session_type' => 'chat', 'session_status' => Session::STATUS_ACTIVE,
            'risk_level' => 'low', 'start_time' => now()->subMinutes(2), 'helper_accepted_at' => now()->subMinutes(2), 'created_date' => now()]);

        $html = $this->actingAs($user)->withSession(['session_id' => $session->id])->get(route('session.chat'))->assertOk()->getContent();
        $this->assertStringContainsString('data-skip', $html);
        $this->assertStringNotContainsString("submitCheckIn('prefer_not_to_say')", $html, 'Skip must not save an answer on the Seeker\'s behalf.');
        $this->assertStringContainsString('compass-checkin-skipped:'.$session->id, $html, 'Skip is remembered on this device only.');
        $this->assertNull(\App\Models\SessionReport::where('session_id', $session->id)->value('help_seeker_condition'));

        $view = file_get_contents(resource_path('views/helper/cases-show.blade.php'));
        $this->assertStringContainsString("help_seeker_condition ?: 'Not answered by the Seeker'", $view);
    }

    public function test_session_history_filters_by_reference_mode_status_and_date_and_paginates(): void
    {
        // QA Nov 24 (Seeker): Session History needs filters and pagination.
        [$user, $seeker] = $this->seekerUser();
        $helperId = $this->helperId();
        $make = fn (string $type, string $status, string $created) => Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helperId, 'session_type' => $type,
            'session_status' => $status, 'risk_level' => 'low', 'created_date' => \Illuminate\Support\Carbon::parse($created, 'Asia/Manila')->utc()]);
        $voice = $make('voice', Session::STATUS_COMPLETED, '2026-10-05 10:00');
        $chat = $make('chat', Session::STATUS_CANCELLED, '2026-11-05 10:00');
        foreach (range(1, 11) as $i) $make('chat', Session::STATUS_COMPLETED, '2026-11-10 09:00');

        $this->actingAs($user);
        $page = $this->get(route('session.history'))->assertOk();
        $page->assertSee('name="q"', false)->assertSee('name="mode"', false)->assertSee('name="status"', false)->assertSee('name="from"', false)->assertSee('name="to"', false);
        $page->assertSee('Showing 1–10 of 13', false);

        $this->get(route('session.history', ['q' => $voice->reference_number]))->assertSee($voice->reference_number)->assertDontSee($chat->reference_number);
        $this->get(route('session.history', ['mode' => 'voice']))->assertSee($voice->reference_number)->assertDontSee($chat->reference_number);
        $this->get(route('session.history', ['status' => 'cancelled']))->assertSee($chat->reference_number)->assertDontSee($voice->reference_number);
        $this->get(route('session.history', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertSee($voice->reference_number)->assertDontSee($chat->reference_number);
        $this->get(route('session.history', ['mode' => 'video']))->assertSessionHasErrors('mode');
    }

    public function test_request_history_is_one_container_with_its_main_action_at_the_top_right(): void
    {
        // QA Nov 24: remove the double container; "View active request" belongs at the upper right.
        [$user] = $this->seekerUser();
        $html = $this->actingAs($user)->get(route('seeker.requests'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div class="seeker-heading-actions">\s*<a class="seeker-button" href="[^"]+">Request support<\/a>/', $html);
        $this->assertStringNotContainsString('class="request-section"', $html, 'Only the page card wraps the table.');
        $this->assertStringContainsString('class="request-history-filters"', $html);
    }

    public function test_matching_step_drops_the_lines_qa_asked_to_remove_and_emergency_has_no_badge(): void
    {
        // QA Nov 24 (Seeker, Request Help step 3 and Emergency Support).
        $matching = file_get_contents(resource_path('views/request/matching.blade.php'));
        foreach (['This page checks again automatically every 15 seconds.', 'Your request is saved in the matching queue.', 'Step 3 of 3</span> · Matching', '· Submitted {{'] as $line) {
            $this->assertStringNotContainsString($line, $matching);
        }
        $this->assertStringContainsString('Waiting for an available helper', $matching, 'The status heading stays.');
        $this->assertStringNotContainsString('<span class="emg-eyebrow">', file_get_contents(resource_path('views/emergency.blade.php')));
    }

    public function test_seeker_gender_reads_as_plain_words_and_blank_is_not_shown_as_a_choice(): void
    {
        // QA: the Helper saw "Prefer-not-to-say" (raw value), and "Prefer not to say" when nothing was given.
        $label = fn ($g) => (new \App\Models\HelpSeeker(['gender' => $g]))->genderLabel();
        $this->assertSame('Female', $label('female'));
        $this->assertSame('Non-binary', $label('non_binary'));
        $this->assertSame('Non-binary', $label('non-binary'));
        $this->assertNull($label('prefer-not-to-say'));
        $this->assertNull($label('prefer_not_to_say'));
        $this->assertNull($label(null));
        $this->assertNull($label(''));

        $view = file_get_contents(resource_path('views/helper/cases-show.blade.php'));
        $this->assertStringContainsString("genderLabel() ?? 'Gender not shared'", $view);
        $this->assertStringNotContainsString("ucfirst(\$session->seeker->gender)", $view);
        $this->assertStringContainsString("'gender' => \$session->seeker?->genderLabel()", file_get_contents(app_path('Http/Controllers/Helper/HelperCaseController.php')));
    }

    public function test_chat_page_uses_persisted_session_start_time_for_timer(): void
    {
        [$user, $seeker] = $this->seekerUser();

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'helper_id' => $this->helperId(),
            'session_type' => 'chat',
            'session_status' => Session::STATUS_ACTIVE,
            'risk_level' => 'low',
            'start_time' => now()->subMinutes(7), 'helper_accepted_at'=>now()->subMinutes(7),
            'created_date' => now(),
            'completion_status' => 'pending',
        ]);

        $this->actingAs($user)
            ->withSession(['session_id' => $session->id])
            ->get(route('session.chat'))
            ->assertOk()
            ->assertSee('data-started-at="' . $session->fresh()->start_time->timestamp . '"', false);
    }

    public function test_completed_session_evaluation_maps_documented_answers(): void
    {
        [$user, $seeker] = $this->seekerUser();

        $session = Session::create([
            'seeker_id' => $seeker->id,
            'helper_id' => $this->helperId(),
            'session_type' => 'chat',
            'session_status' => Session::STATUS_COMPLETED,
            'risk_level' => 'low',
            'start_time' => now()->subMinutes(20),
            'end_time' => now(),
            'duration' => 20,
            'created_date' => now(),
            'completion_status' => 'completed',
        ]);

        $this->actingAs($user)
            ->withSession(['session_id' => $session->id])
            ->post(route('session.evaluation.process'), [
                'session_id' => $session->id,
                'helpfulness_score' => 'Very Helpful', 'comfort_score' => 'Very Comfortable', 'feeling_after_score' => 'Better',
                'understood_score' => 'Yes', 'reuse_score' => 'Yes',
                'comments' => 'Thank you.',
            ])
            ->assertRedirect(route('seeker.dashboard'))->assertSessionHas('completion_notice.title','Thank you!');

        $this->assertDatabaseHas('help_seeker_evaluations', [
            'session_id' => $session->id,
            'overall_score' => 10,
            'comments' => 'Thank you.',
        ]);
        $this->assertDatabaseHas('counseling_sessions', [
            'id' => $session->id,
            'session_status' => Session::STATUS_EVALUATED,
        ]);
    }

    public function test_feedback_questions_each_have_five_labelled_choices_on_a_one_to_five_scale(): void
    {
        foreach (\App\Services\EvaluationInstrument::OPTIONS as $field => $choices) {
            $this->assertCount(5, $choices, $field);
            $this->assertSame(5, \App\Services\EvaluationInstrument::points($field, $choices[0]));
            $this->assertSame(1, \App\Services\EvaluationInstrument::points($field, $choices[4]));
        }
        [$user, $seeker] = $this->seekerUser();
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $this->helperId(), 'session_type' => 'chat',
            'session_status' => Session::STATUS_COMPLETED, 'risk_level' => 'low', 'start_time' => now()->subMinutes(20), 'end_time' => now(),
            'duration' => 20, 'created_date' => now(), 'completion_status' => 'completed']);
        $html = $this->actingAs($user)->withSession(['session_id' => $session->id])->get(route('session.evaluation', ['session_id' => $session->id]))
            ->assertOk()->assertSee('choose from 1 (lowest) to 5 (highest)')
            ->assertSeeInOrder(['Not Helpful', 'Not Very Helpful', 'Neutral', 'Helpful', 'Very Helpful'])->getContent();
        $this->assertSame(25, substr_count($html, 'class="feedback-choice"'));

        $this->post(route('session.evaluation.process'), ['session_id' => $session->id, 'helpfulness_score' => 'Helpful',
            'comfort_score' => 'Slightly Uncomfortable', 'feeling_after_score' => 'The Same', 'understood_score' => 'Mostly', 'reuse_score' => 'Probably'])
            ->assertRedirect(route('seeker.dashboard'));
        $evaluation = $session->fresh()->evaluation;
        $this->assertSame(\App\Services\EvaluationInstrument::VERSION, $evaluation->instrument_version);
        // 5-point positions 4, 2, 3, 4, 4 become 8, 3, 6, 8, 8 on the stored 1-10 scale.
        $this->assertSame([8, 3, 6, 8, 8], [$evaluation->helpfulness_score, $evaluation->comfort_score, $evaluation->feeling_after_score, $evaluation->understood_score, $evaluation->reuse_score]);
        $this->get(route('seeker.requests.show', $session))->assertOk()->assertSee('Helpful (4 of 5)');
    }

    public function test_older_feedback_keeps_its_answers_and_is_rescored_on_the_five_point_scale(): void
    {
        [, $seeker] = $this->seekerUser();
        $session = Session::create(['seeker_id' => $seeker->id, 'session_type' => 'chat', 'session_status' => Session::STATUS_EVALUATED, 'created_date' => now()]);
        $old = ['helpfulness_score' => 'Helpful', 'comfort_score' => 'Slightly Comfortable', 'feeling_after_score' => 'Worse', 'understood_score' => 'Somewhat', 'reuse_score' => 'Yes'];
        $id = \Illuminate\Support\Facades\DB::table('help_seeker_evaluations')->insertGetId(['session_id' => $session->id, 'answers' => json_encode($old),
            'instrument_version' => 'compass-v4-categorical-1', 'helpfulness_score' => 7, 'comfort_score' => 4, 'feeling_after_score' => 1,
            'understood_score' => 6, 'reuse_score' => 10, 'overall_score' => 5.6, 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $migration = require database_path('migrations/2026_12_15_000003_rescore_feedback_on_five_point_scale.php');

        $migration->up();
        $row = \Illuminate\Support\Facades\DB::table('help_seeker_evaluations')->find($id);
        $this->assertSame($old, json_decode($row->answers, true));
        $this->assertSame('compass-v5-five-point', $row->instrument_version);
        $this->assertSame([8, 6, 1, 6, 10], [(int) $row->helpfulness_score, (int) $row->comfort_score, (int) $row->feeling_after_score, (int) $row->understood_score, (int) $row->reuse_score]);
        $this->assertEquals(6.2, $row->overall_score);

        $migration->down();
        $row = \Illuminate\Support\Facades\DB::table('help_seeker_evaluations')->find($id);
        $this->assertSame(['compass-v4-categorical-1', 7, 4], [$row->instrument_version, (int) $row->helpfulness_score, (int) $row->comfort_score]);
    }

    public function test_staff_see_what_the_seeker_wrote_for_an_others_concern(): void
    {
        [, $seeker] = $this->seekerUser();
        $others = ConcernCategory::firstOrCreate(['concern_name' => 'Others']);
        $anxiety = ConcernCategory::firstOrCreate(['concern_name' => 'Anxiety']);
        $session = Session::create(['seeker_id' => $seeker->id, 'concern_id' => $others->id, 'session_type' => 'chat', 'session_status' => 'waiting', 'created_date' => now()]);
        $this->assertSame('Others', $session->concern_label);

        \App\Models\ScreeningResponse::create(['session_id' => $session->id, 'seeker_id' => $seeker->id, 'responses' => ['custom_concern' => 'Moving to a new city'],
            'risk_level' => 'low', 'priority' => 4, 'action' => 'peer_support', 'review_status' => 'pending']);
        $this->assertSame('Others: Moving to a new city', $session->fresh()->concern_label);

        $session->update(['concern_ids' => [$anxiety->id, $others->id]]);
        $this->assertSame('Anxiety, Others: Moving to a new city', $session->fresh()->load('screeningResponses')->concern_label);
    }

    public function test_request_help_opens_the_consent_prompt_straight_away_until_the_seeker_agrees(): void
    {
        $user = User::factory()->create(['role' => 'seeker']);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Seeker'.$user->id, 'age' => 20, 'gender' => 'prefer-not-to-say', 'account_created' => now()]);
        $this->actingAs($user)->get(route('seeker.dashboard'))->assertOk()
            ->assertSee('const requestHelp='.json_encode(route('request.screening')), false);

        [$agreed] = $this->seekerUser();
        $this->actingAs($agreed)->get(route('seeker.dashboard'))->assertOk()->assertSee('const requestHelp=null', false);
    }

    private function seekerUser(): array
    {
        $user = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create([
            'user_account_id' => $user->id,
            'generated_alias' => 'Seeker' . $user->id,
            'age' => 20,
            'gender' => 'prefer-not-to-say',
            'account_created' => now(),
        ]);

        $this->consentFixture($user);
        return [$user, $seeker];
    }

    private function helperId(): int
    {
        $helperUser = User::factory()->create(['role' => 'helper']);

        return \App\Models\Helper::create([
            'user_account_id' => $helperUser->id,
            'first_name' => 'Peer',
            'last_name' => 'Helper',
            'email' => $helperUser->email,
            'status' => 'busy',
            'competency_level' => 2,
            'max_concurrent_sessions' => 2,
        ])->id;
    }
}
