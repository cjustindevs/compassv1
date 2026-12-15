<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAdviserWorld;
use Tests\TestCase;

class AdviserRedesignPagesTest extends TestCase
{
    use BuildsAdviserWorld;
    use RefreshDatabase;

    public function test_dashboard_has_header_and_one_bell_slot(): void
    {
        $adviser = $this->adviser();

        $html = $this->actingAs($adviser->user)->get(route('adviser.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-page-header', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'data-notification-slot'));
        $this->assertSame(0, substr_count($html, 'data-page-slot'));
    }

    public function test_dashboard_puts_charts_beside_kpis_previews_five_helpers_and_shows_activity_timeline(): void
    {
        $adviser = $this->adviser();
        foreach (range(1, 6) as $i) $this->helperFor($adviser);
        $this->documentedReport($adviser);
        \App\Models\HelperAvailabilityLog::create(['helper_id' => \App\Models\Helper::where('adviser_id', $adviser->id)->first()->id, 'previous_status' => 'unavailable', 'new_status' => 'available', 'changed_at' => now()]);

        $html = $this->actingAs($adviser->user)->get(route('adviser.dashboard'))->assertOk()->getContent();

        $this->assertLessThan(strpos($html, 'Session documentation'), strpos($html, 'class="co-charts"'), 'Charts sit right after the KPI cards.');
        $this->assertLessThan(strpos($html, 'Session documentation'), strpos($html, 'id="competency-comparison"'));
        preg_match('/aria-label="Supervised Helpers"[\s\S]*?<\/table>/', $html, $helpers);
        $this->assertSame(5, substr_count($helpers[0] ?? '', '<tr') - 1, 'Header row plus five Helpers.');
        $this->assertStringContainsString('Showing 5 of 7 Helpers', $html);
        $this->assertStringContainsString('class="av-timeline"', $html);
        $this->assertMatchesRegularExpression('/<li class="av-timeline-item av-timeline-item--helper">\s*<span class="av-timeline-icon"/', $html);
        $this->assertStringContainsString('class="co-kpi-period"', $html);
    }

    public function test_competency_chart_leaves_out_helpers_with_no_evaluation_and_lists_them_apart(): void
    {
        $adviser = $this->adviser();
        $scored = $this->helperFor($adviser);
        $scored->update(['first_name' => 'Scored', 'last_name' => 'Helper']);
        $quiet = $this->helperFor($adviser);
        $quiet->update(['first_name' => 'Quiet', 'last_name' => 'Helper']);
        $row = fn ($helper, $score) => ['helper' => $helper->fresh(), 'score' => $score, 'count' => 0, 'needs_attention' => false, 'weakest' => null];
        $rows = new \Illuminate\Pagination\LengthAwarePaginator(collect([$row($scored, 4.0), $row($quiet, null)]), 2, 10);
        $comparison = ['dates' => [], 'options' => ['overall_score' => 'Overall'], 'skill' => 'overall_score', 'sort' => 'lowest', 'rows' => $rows];

        $this->actingAs($adviser->user);
        $html = (string) $this->blade('<x-adviser-competency-comparison :comparison="$comparison" />', ['comparison' => $comparison]);
        $this->assertMatchesRegularExpression('/class="ac-unevaluated"[^>]*>[\s\S]*?Quiet Helper/', $html);
        preg_match('/<section[^>]*class="[^"]*ac-chart-card[\s\S]*?<\/section>/', $html, $chart);
        $this->assertNotEmpty($chart, 'Chart renders for the scored Helper.');
        $this->assertStringContainsString('Scored Helper', $chart[0]);
        $this->assertStringNotContainsString('Quiet Helper', $chart[0]);
    }

    public function test_attention_strip_lists_only_waiting_work(): void
    {
        $adviser = $this->adviser();

        $this->actingAs($adviser->user)->get(route('adviser.dashboard'))
            ->assertOk()->assertDontSee('Needs your attention');

        $this->documentedReport($adviser);
        $this->activeEmergency($adviser);

        $this->actingAs($adviser->user)->get(route('adviser.dashboard'))
            ->assertOk()
            ->assertSee('Needs your attention')
            ->assertSee('Evaluations due')
            ->assertSee('href="'.route('adviser.evaluations').'"', false)
            ->assertSee('Emergencies open')
            ->assertSee('href="'.route('adviser.emergencies').'"', false)
            ->assertDontSee('Referrals to review');
    }

    public function test_attention_counts_match_sidebar_badges(): void
    {
        $adviser = $this->adviser();
        $this->documentedReport($adviser);
        $this->documentedReport($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.dashboard'))->assertOk()->getContent();

        preg_match('/id="evalBadge"[^>]*>\s*(\d+)/', $html, $badge);
        preg_match('/ui-attention-count">(\d+)<\/strong>\s*<span class="ui-attention-label">Evaluations due/', $html, $strip);

        $this->assertNotEmpty($badge);
        $this->assertNotEmpty($strip);
        $this->assertSame('2', $strip[1]);
        $this->assertSame($badge[1], $strip[1]);
    }

    public function test_pending_evaluations_matches_reference(): void
    {
        $adviser = $this->adviser();
        $high = $this->documentedReport($adviser, 'completed', 'high');
        $low = $this->documentedReport($adviser);

        $this->actingAs($adviser->user)->get(route('adviser.evaluations'))
            ->assertOk()
            ->assertSee('ui-kpi--red', false)
            ->assertSee('ui-kpi-icon', false)
            ->assertDontSee('Evaluation Process')
            ->assertDontSee('eval-steps-dots', false)
            ->assertSee('Awaiting review')
            ->assertSee('2 sessions')
            ->assertSee('ui-eval-row--high', false)
            ->assertSee('Awaiting evaluation')
            ->assertSee($high->session->reference_number ?: '#'.$high->session_id)
            ->assertSee('aria-label="View Session"', false)
            ->assertSee(route('adviser.evaluate', $high->id), false)
            ->assertSee(route('adviser.session.show', $low->session_id), false)
            ->assertDontSee('⋮');

        $html = $this->actingAs($adviser->user)->get(route('adviser.evaluations'))->getContent();
        $this->assertSame(2, substr_count($html, 'data-eval-row'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_pending_evaluations_show_due_dates_and_overdue_after_three_days(): void
    {
        $adviser = $this->adviser();
        $fresh = $this->documentedReport($adviser);
        $old = $this->documentedReport($adviser);
        $old->session->forceFill(['end_time' => now()->subDays(4)])->save();

        $html = $this->actingAs($adviser->user)->get(route('adviser.evaluations'))->assertOk()->getContent();

        $this->assertSame(3, config('app.evaluation_deadline_days'));
        $this->assertSame(1, substr_count($html, 'ui-badge--red">Overdue</span>'));
        $this->assertStringContainsString('Due '.$fresh->session->end_time->copy()->addDays(3)->timezone('Asia/Manila')->format('M d'), $html);
    }

    public function test_pending_evaluations_empty_state_keeps_held_and_undocumented_notes(): void
    {
        $adviser = $this->adviser();
        $this->documentedReport($adviser, 'active');
        $report = $this->documentedReport($adviser);
        $report->update(['session_summary' => null, 'personal_reflection' => null]);

        $this->actingAs($adviser->user)->get(route('adviser.evaluations'))
            ->assertOk()
            ->assertSee('All caught up!')
            ->assertSee('withheld')
            ->assertSee('until the session is completed or evaluated')
            ->assertSee('awaiting')
            ->assertSee('session documentation from the Helper')
            ->assertDontSee('data-eval-row', false);
    }

    public function test_pending_evaluations_uses_pending_completed_archived_tabs(): void
    {
        $adviser = $this->adviser();
        $pending = $this->documentedReport($adviser);
        $reviewed = $this->documentedReport($adviser);
        $reviewed->update(['adviser_reviewed' => true]);
        $this->actingAs($adviser->user);

        $html = $this->get(route('adviser.evaluations'))->assertOk()->getContent();
        $this->assertStringContainsString('<nav class="ui-tabs" aria-label="Evaluation lists">', $html);
        $this->assertStringContainsString('tab=completed', $html);
        $this->assertStringContainsString('history=archived', $html);
        $this->assertStringContainsString('data-eval-row', $html);
        $this->assertStringNotContainsString('Completed reviews', $html, 'The Pending tab shows only pending sessions.');
        $this->assertStringNotContainsString('Recent reviews', $html);

        $completed = $this->get(route('adviser.evaluations', ['tab' => 'completed']))->assertOk()->getContent();
        $this->assertStringContainsString('Completed reviews', $completed);
        $this->assertStringNotContainsString('data-eval-row', $completed);
        $this->assertStringContainsString(route('adviser.archive.store'), $completed);
        $this->assertStringContainsString('Quality supervision leads to quality support.', $completed);

        $archived = $this->get(route('adviser.evaluations', ['tab' => 'archived', 'history' => 'archived']))->assertOk()->getContent();
        $this->assertStringContainsString('No archived reviews', $archived);
        $this->assertStringContainsString('No completed reviews have been archived.', $archived);
    }

    public function test_evaluate_form_has_sections_save_bar_and_unchanged_contract(): void
    {
        $adviser = $this->adviser();
        $report = $this->documentedReport($adviser);

        $response = $this->actingAs($adviser->user)->get(route('adviser.evaluate', $report->id))
            ->assertOk()
            ->assertSee('Back to Pending Evaluations')
            ->assertSee('ui-save-bar', false)
            ->assertSee('action="'.route('adviser.evaluate.store', $report->id).'"', false)
            ->assertSee('id="evaluationDeclaration"', false)
            ->assertSee('openConversation', false)
            ->assertSee('Session record')
            ->assertSee('Your evaluation');

        foreach (['active_listening', 'empathy', 'ethical_practices', 'referral_accuracy', 'respect_professionalism'] as $name) {
            $response->assertSee('data-target="'.$name.'"', false)->assertSee('name="'.$name.'"', false);
        }
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_evaluate_validation_errors_show_next_to_fields_and_open_the_save_bar(): void
    {
        $adviser = $this->adviser();
        $report = $this->documentedReport($adviser);

        $this->actingAs($adviser->user)->from(route('adviser.evaluate', $report->id))
            ->post(route('adviser.evaluate.store', $report->id), [])
            ->assertRedirect(route('adviser.evaluate', $report->id));

        $this->actingAs($adviser->user)->get(route('adviser.evaluate', $report->id))
            ->assertOk()
            ->assertSee('ui-save-bar is-visible', false)
            ->assertSee('ui-field-error', false);
    }

    public function test_pending_evaluations_has_client_side_controls_and_no_server_filter(): void
    {
        $adviser = $this->adviser();
        $this->documentedReport($adviser, 'completed', 'high');
        $this->documentedReport($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.evaluations'))
            ->assertOk()
            ->assertSee('id="evalSearch"', false)
            ->assertSee('id="evalRisk"', false)
            ->assertSee('id="evalSort"', false)
            // QA (Nov 21): newest documentation first by default; risk order stays available.
            ->assertSee('<select id="evalSort" data-control="select">
                        <option value="newest" selected>Newest First</option>', false)
            ->assertSee('<option value="risk">Highest Risk First</option>', false)
            ->assertSee('id="evalNoMatch"', false)
            ->assertSee('eval-list-filter.js', false)
            ->assertSee('data-risk="high"', false)
            ->assertSee('data-time=', false)
            ->assertSee('data-search=', false)
            ->getContent();
        $this->assertSame(2, substr_count($html, 'data-eval-row'));

        $filtered = $this->actingAs($adviser->user)->get(route('adviser.evaluations', ['q' => 'x', 'risk' => 'high']))->getContent();
        $this->assertSame(2, substr_count($filtered, 'data-eval-row'));
    }

    private function pendingScreening(\App\Models\Adviser $adviser): \App\Models\Session
    {
        $owner = \App\Models\User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = \App\Models\HelpSeeker::create(['user_account_id' => $owner->id, 'generated_alias' => 'Alias'.$owner->id, 'age' => 20, 'gender' => 'prefer-not-to-say']);

        return \App\Models\Session::create(['seeker_id' => $seeker->id, 'session_type' => 'chat', 'session_status' => 'pending_review',
            'workflow_state' => 'adviser_review_required', 'requires_adviser_review' => true, 'risk_level' => null,
            'review_adviser_id' => $adviser->id, 'created_date' => now()]);
    }

    public function test_screenings_page_header_filters_and_forms(): void
    {
        $adviser = $this->adviser();
        $session = $this->pendingScreening($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.screenings'))->assertOk()
            ->assertSee(route('adviser.screenings.review', $session), false)->getContent();

        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(3, substr_count($html, 'data-filter="'));
        $this->assertStringContainsString('ui-card', $html);
    }

    public function test_screening_conversation_has_back_link_and_summary(): void
    {
        $adviser = $this->adviser();
        $session = $this->pendingScreening($adviser);
        $session->update(['helper_id' => $this->helperFor($adviser)->id, 'session_status' => 'completed']);

        $this->actingAs($adviser->user)
            ->withSession(['adviser_transcript.'.$session->id => ['actor_id' => $adviser->user->id, 'purpose' => 'referral_review', 'expires_at' => now()->addMinutes(5)->timestamp]])
            ->get(route('adviser.screenings.conversation', $session))
            ->assertOk()->assertSee('ui-back-link', false)->assertSee('Back to Screening Reviews')
            ->assertSee('data-page-header', false);
    }

    public function test_manage_helpers_drops_the_can_take_sessions_column_and_detail_keeps_the_reasons(): void
    {
        $adviser = $this->adviser();
        $helper = $this->helperFor($adviser);
        $this->actingAs($adviser->user);

        $list = $this->get(route('adviser.helpers'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Can take sessions', $list);
        $this->assertStringNotContainsString('blocker', $list);
        $this->assertStringContainsString('aria-label="View Helper"', $list);

        $this->get(route('adviser.helper.show', ['id' => $helper->id]))->assertOk()->assertSee('Account active');
    }

    public function test_manage_helpers_uses_shared_blocks(): void
    {
        $adviser = $this->adviser();
        $this->helperFor($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.helpers'))->assertOk()
            ->assertSee('data-dialog-open="addHelperDialog"', false)->assertSee('Add a Helper')
            ->assertSee(route('adviser.helpers.export'), false)->getContent();
        $this->assertStringContainsString('ui-kpis', $html);
        $this->assertStringContainsString('ui-table--stack', $html);
        $this->assertStringContainsString('data-label="Helper"', $html);
        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertSame(1, substr_count($html, '<h1'));

        $this->actingAs($adviser->user)->get(route('adviser.helpers', ['status' => 'offline']))->assertOk()
            ->assertSee('ui-chip', false)->assertSee('Remove filter Status: offline');
    }

    public function test_helper_detail_and_matching_have_back_link_and_summary(): void
    {
        $adviser = $this->adviser();
        $helper = $this->helperFor($adviser);

        $detail = $this->actingAs($adviser->user)->get(route('adviser.helper.show', ['id' => $helper->id]))->assertOk()
            ->assertSee('ui-back-link', false)->assertSee('Back to Manage Helpers')
            ->assertSee(route('adviser.helpers.reassign'), false)->getContent();
        $this->assertSame(1, substr_count($detail, 'data-page-header'));
        $this->assertSame(1, substr_count($detail, '<h1'));
        $this->assertStringContainsString('ui-card', $detail);

        $match = $this->actingAs($adviser->user)->get(route('adviser.helper.matching', ['id' => $helper->id]))->assertOk()
            ->assertSee('ui-back-link', false)->assertSee('Back to Manage Helpers')
            ->assertSee(route('adviser.helper.competency.update', $helper->id), false)->getContent();
        $this->assertSame(1, substr_count($match, '<h1'));
        $this->assertStringContainsString('ui-table--stack', $match);
    }

    public function test_add_helper_form_keeps_ids_and_action(): void
    {
        $adviser = $this->adviser();

        $this->actingAs($adviser->user)->get(route('adviser.helpers'))->assertOk()
            ->assertSee(route('adviser.helpers.store'), false)
            ->assertSee('id="hcEmail"', false)->assertSee('id="hcFirst"', false)->assertSee('id="hcEvidence"', false)
            ->assertSee('id="hcAccount"', false)->assertSee('id="hcProof"', false)->assertSee('id="hcAfter"', false);
    }

    private function pendingReferral(\App\Models\Adviser $adviser, string $priority = 'emergency'): \App\Models\Referral
    {
        $helper = $this->helperFor($adviser);
        $seekerUser = \App\Models\User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = \App\Models\HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'RefSeeker'.$seekerUser->id]);
        $session = \App\Models\Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'review_adviser_id' => $adviser->id, 'session_status' => 'active', 'session_type' => 'chat', 'start_time' => now(), 'created_date' => now()]);

        return \App\Models\Referral::create(['session_id' => $session->id, 'helper_id' => $helper->id, 'adviser_id' => $adviser->id,
            'status' => 'pending_adviser', 'priority_level' => $priority, 'referral_reason' => 'Needs follow-up.', 'referral_date' => now()]);
    }

    public function test_referral_queue_uses_shared_blocks_and_keeps_modals(): void
    {
        $adviser = $this->adviser();
        $this->pendingReferral($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.referrals'))->assertOk()->getContent();

        $this->assertStringContainsString('ui-kpi--red', $html);
        $this->assertStringContainsString('ui-table--stack', $html);
        $this->assertStringContainsString('id="approveModal"', $html);
        $this->assertStringContainsString('id="approveForm"', $html);
        $this->assertStringContainsString('id="rejectModal"', $html);
        $this->assertStringContainsString('id="rejectForm"', $html);
        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_referral_detail_has_back_link_summary_and_forms(): void
    {
        $adviser = $this->adviser();
        $referral = $this->pendingReferral($adviser, 'low');

        $html = $this->actingAs($adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertSee('ui-back-link', false)->assertSee('Back to Referral Queue')
            ->assertSee('id="approveForm"', false)->assertSee('id="reviseForm"', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertMatchesRegularExpression('#<form[^>]*id="approveForm"[^>]*action="[^"]*/approve"#', $html);
        $this->assertStringContainsString('ui-card', $html);
    }

    public function test_referral_detail_makeover_shows_progress_one_action_card_and_a_facts_panel(): void
    {
        $adviser = $this->adviser();
        $referral = $this->pendingReferral($adviser, 'low');

        $html = $this->actingAs($adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()->getContent();

        // Progress tracker: the Adviser review is the current step.
        $this->assertStringContainsString('data-referral-progress', $html);
        $this->assertMatchesRegularExpression('#<li class="referral-tracker__step is-current"\s+aria-current="step"\s*>\s*<span class="referral-tracker__dot"[^>]*>2</span>\s*<span class="referral-tracker__label">Approved</span>#', $html);
        $this->assertStringContainsString('Next: a COMPASS Adviser reviews the recommendation.', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="step"'));

        // The review actions sit together in "What to do now", not at the bottom of the page.
        $next = substr($html, strpos($html, 'id="referralNextStepTitle"'), 6000);
        foreach (['Review and approve referral', 'Request Revision', 'Reject Referral'] as $action) {
            $this->assertStringContainsString($action, $next, $action);
        }

        // Facts once, in the side panel.
        $this->assertStringContainsString('<aside class="rd-side" aria-label="Referral facts">', $html);
        $this->assertSame(1, substr_count($html, '<dt>Professional</dt>'));
        $this->assertStringNotContainsString('Professional coordination', $html);
    }

    public function test_referral_detail_shows_a_short_case_reference_once_not_the_link_token(): void
    {
        $adviser = $this->adviser();
        $referral = $this->pendingReferral($adviser, 'low');
        $label = 'CASE-'.str_pad((string) $referral->id, 4, '0', STR_PAD_LEFT);

        $this->assertSame($label, $referral->case_label);
        $html = $this->actingAs($adviser->user)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, $label));
        $this->assertStringContainsString('<dt>Case reference</dt><dd>'.$label.'</dd>', $html);
        $this->assertStringNotContainsString('Case reference 6579', $html, 'The encrypted link token is never shown as text.');
        $this->assertDoesNotMatchRegularExpression('#<dd>[0-9a-f]{40,}</dd>#', $html);
    }

    public function test_original_wording_is_kept_on_redesigned_pages(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser->user);

        $this->get(route('adviser.reports'))->assertOk()->assertSee('Export case CSV')->assertSee('Export case PDF');
        $this->get(route('adviser.helpers'))->assertOk()->assertSee('Proof of eligibility')->assertDontSee('Qualification evidence');
        $this->get(route('adviser.helpers'))->assertOk()->assertSee('Advanced / Expert competency');
        $this->get(route('adviser.emergencies'))->assertOk()->assertSee('>Search</button>', false)->assertDontSee('>Apply</button>', false);
        $this->get(route('adviser.dashboard'))->assertOk()->assertDontSee('data-label="Action">', false);
    }

    public function test_emergencies_list_uses_kpis_tabs_and_search(): void
    {
        $adviser = $this->adviser();
        $this->activeEmergency($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.emergencies', ['q' => 'Safe']))->assertOk()->getContent();

        $this->assertStringContainsString('ui-kpi--red', $html);
        $this->assertStringContainsString('id="emergencySearch"', $html);
        $this->assertStringContainsString('ui-table--stack', $html);
        $this->assertStringContainsString('ui-chip', $html);
        $this->assertMatchesRegularExpression('#<a[^>]*href="[^"]*tab=active"[^>]*>\s*Active#', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'data-page-header'));
    }

    public function test_emergency_detail_has_back_link_summary_and_keeps_forms(): void
    {
        $adviser = $this->adviser();
        $alert = $this->activeEmergency($adviser);

        $html = $this->actingAs($adviser->user)->get(route('adviser.emergencies.show', $alert->id))->assertOk()
            ->assertSee('ui-back-link', false)->assertSee('Back to Emergencies')
            ->assertSee('id="resolutionNotes"', false)->assertSee('id="handoffReason"', false)
            ->assertSee('id="reviewAction"', false)->assertSee('id="coordinatorId"', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertStringContainsString(route('adviser.emergencies.resolve', $alert->id), $html);
        $this->assertStringContainsString(route('adviser.emergencies.coordinator', $alert->id), $html);
        $this->assertStringContainsString('data-focus-label="Resolve emergency"', $html);
    }

    public function test_live_sessions_page_and_watch_page(): void
    {
        $adviser = $this->adviser();
        $helper = $this->helperFor($adviser);
        $seekerUser = \App\Models\User::factory()->create(['role' => 'seeker']);
        $seeker = \App\Models\HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'QuietOwl'.$seekerUser->id, 'pseudo_id' => 'PS-T11-'.$seekerUser->id]);
        $session = \App\Models\Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_status' => 'active', 'session_type' => 'chat',
            'start_time' => now()->subMinutes(5), 'helper_accepted_at' => now()->subMinutes(5), 'created_date' => now()]);

        $list = $this->actingAs($adviser->user)->get(route('adviser.live.index'))->assertOk()->assertSee('Watch live')->getContent();
        $this->assertSame(1, substr_count($list, 'data-page-header'));
        $this->assertSame(1, substr_count($list, '<h1'));

        $watch = $this->get(route('adviser.live.show', $session->id))->assertOk()
            ->assertSee('ui-back-link', false)->assertSee('data-live-note-form', false)
            ->assertSee('id="lwNote"', false)->assertSee('id="lwCoach"', false)->assertSee('id="lwTranscript"', false)
            ->getContent();
        $this->assertSame(1, substr_count($watch, 'data-page-header'));
        $this->assertSame(1, substr_count($watch, '<h1'));
        $this->assertStringContainsString(route('adviser.live.feed', $session->id), $watch);
        $this->assertStringContainsString(route('adviser.live.notes', $session->id), $watch);
    }

    public function test_transcript_pages_have_header_and_back_link(): void
    {
        $adviser = $this->adviser();
        $report = $this->documentedReport($adviser);

        $list = $this->actingAs($adviser->user)->get(route('adviser.transcripts'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($list, 'data-page-header'));
        $this->assertSame(1, substr_count($list, '<h1'));

        $detail = $this->get(route('adviser.session.show', $report->session_id))->assertOk()->assertSee('ui-back-link', false)->getContent();
        $this->assertSame(1, substr_count($detail, '<h1'));
    }

    public function test_transcripts_are_a_paged_filterable_table_with_access_in_a_dialog(): void
    {
        $adviser = $this->adviser();
        $report = $this->documentedReport($adviser);
        $id = $report->session_id;

        $html = $this->actingAs($adviser->user)->get(route('adviser.transcripts'))->assertOk()->getContent();
        $this->assertStringContainsString('data-table-pager', $html);
        $this->assertStringContainsString('js/table-pager.js', $html);
        preg_match_all('/<th[^>]*>([^<]+)</', $html, $heads);
        $this->assertSame(['Session ID', 'Helper', 'Date and time (PHT)', 'Session status', 'Verification', 'Transcript', 'Call recording', 'Actions'], array_map('trim', $heads[1]));
        $this->assertMatchesRegularExpression('/<select[^>]*data-pager-size[^>]*>\s*<option value="10"[^>]*>10<\/option>\s*<option value="15">15<\/option>\s*<option value="25">25<\/option>\s*<option value="50">50<\/option>/', $html);
        foreach (['helper', 'status', 'verification', 'transcript'] as $key) $this->assertStringContainsString('data-pager-filter="'.$key.'"', $html);
        $this->assertMatchesRegularExpression('/<tr data-pager-row[^>]*data-helper="Demo Helper"[^>]*data-status="completed"[^>]*data-transcript="(available|unavailable)"[^>]*data-date="\d{4}-\d{2}-\d{2}"/', $html);
        $this->assertMatchesRegularExpression('/class="at-access-note"[^>]*>\s*<svg/', $html, 'The access notice starts with an info icon.');
        $this->assertStringNotContainsString('<details class="at-record"', $html);
        $this->assertStringContainsString('.ui-table tr[hidden]', file_get_contents(public_path('css/compass-components.css')), 'Stacked phone tables must respect hidden rows.');

        if (str_contains($html, 'data-transcript="available"')) {
            $this->assertStringContainsString('data-dialog-open="transcript-access-'.$id.'"', $html);
            $this->assertMatchesRegularExpression('/<dialog id="transcript-access-'.$id.'" class="workflow-dialog"/', $html);
            $this->assertStringContainsString('action="'.route('adviser.transcript.access', $id).'"', $html);
            $failed = $this->from(route('adviser.transcripts'))->followingRedirects()
                ->post(route('adviser.transcript.access', $id), ['purpose' => 'quality_assurance', 'reason' => 'short'])->getContent();
            $this->assertMatchesRegularExpression('/<dialog id="transcript-access-'.$id.'" class="workflow-dialog"[^>]*data-open-on-load/', $failed);
        }
    }

    public function test_reports_are_tables_with_rows_per_page_and_charts_live_on_the_dashboard(): void
    {
        $adviser = $this->adviser();
        foreach (range(1, 12) as $i) $this->documentedReport($adviser);
        $this->actingAs($adviser->user);

        foreach (['cases', 'performance', 'safety', 'activity'] as $tab) {
            $html = $this->get(route('adviser.reports', ['tab' => $tab]))->assertOk()->getContent();
            $this->assertStringNotContainsString('data-analytics-chart', $html, $tab.' has no charts');
            $this->assertStringContainsString('href="'.route('adviser.dashboard').'"', $html, $tab.' points to the dashboard charts');
        }

        $html = $this->get(route('adviser.reports', ['tab' => 'cases', 'per_page' => 10]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<select[^>]*name="per_page"[^>]*>[\s\S]*?<option value="10"\s+selected>10<\/option>/', $html);
        $this->assertStringContainsString('Showing 1–10 of 12 records', $html);
        $this->assertMatchesRegularExpression('/<form[^>]*class="ui-pagination-size"[\s\S]*?<input type="hidden" name="tab" value="cases">/', $html, 'Changing the page size keeps the filters.');
        $this->get(route('adviser.reports', ['per_page' => 7]))->assertSessionHasErrors('per_page');
    }

    public function test_dashboard_trend_groups_by_day_week_or_month_by_range_length(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser->user);
        $trend = function (array $query) {
            $overview = $this->get(route('adviser.dashboard', $query))->assertOk()->viewData('overview');
            return array_keys(collect($overview['charts'])->firstWhere('title', 'Case trend')['values']);
        };
        $today = now('Asia/Manila');
        $days = $trend(['period' => 'custom', 'from' => $today->copy()->subDays(9)->toDateString(), 'to' => $today->toDateString()]);
        $this->assertCount(10, $days);
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]{2} \d{1,2}$/', $days[0]);
        $weeks = $trend(['period' => 'custom', 'from' => $today->copy()->subDays(89)->toDateString(), 'to' => $today->toDateString()]);
        $this->assertStringStartsWith('Week of ', $weeks[0]);
        $this->assertLessThanOrEqual(15, count($weeks));
        $months = $trend(['period' => 'custom', 'from' => $today->copy()->subDays(299)->toDateString(), 'to' => $today->toDateString()]);
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]{2} \d{4}$/', $months[0]);
    }

    public function test_reports_has_filter_bar_chips_and_kpis(): void
    {
        $adviser = $this->adviser();

        $html = $this->actingAs($adviser->user)->get(route('adviser.reports', ['tab' => 'safety', 'priority' => 'high']))->assertOk()
            ->assertSee('Priority: high')->assertSee('ui-filter-bar', false)->assertSee('ui-kpis', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertStringContainsString('name="priority"', $html);
        $this->assertStringContainsString('tab=cases', $html);
    }

    public function test_schedule_filters_are_labelled_alike_and_the_date_says_what_it_shows(): void
    {
        $adviser = $this->adviser();
        $this->helperFor($adviser);
        $this->actingAs($adviser->user)->get(route('adviser.schedule', ['date' => '2026-12-14']))->assertOk()
            // The date picks where the 30-day duty list starts.
            ->assertSee('<label for="viewDate">Duties from</label>', false)
            ->assertSee('Duties from Dec 14 to Jan 13, 2027', false)
            // Duty Schedules and Helper Workload use the same labelled filter row.
            ->assertSee('<label for="duty-helper">Helper</label>', false)->assertSee('<label for="duty-history">Duties shown</label>', false)
            ->assertSee('<label for="workload-search">Search Helper</label>', false)
            ->assertSee('class="ui-filter-bar schedule-filter"', false)->assertSee('class="ui-filter-bar helper-workload-filter schedule-filter"', false)
            // An empty list explains itself.
            ->assertSee('No duties from Dec 14 to Jan 13, 2027');
        $this->get(route('adviser.schedule', ['date' => '2026-12-14', 'tab' => 'sessions']))->assertOk()
            ->assertSee('<label for="viewDate">Sessions on</label>', false)->assertSee('No support sessions booked on Dec 14, 2026');
    }

    public function test_schedule_dialog_has_no_testing_notice_and_dialog_radios_keep_their_size(): void
    {
        config(['app.enforce_duty_hours' => false]);
        $adviser = $this->adviser();
        $this->helperFor($adviser);
        $html = $this->actingAs($adviser->user)->get(route('adviser.schedule'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Testing mode', $html);
        $this->assertStringNotContainsString('duty-testing', $html);
        $this->assertMatchesRegularExpression('/<div class="duty-choice"><label><input type="radio" name="schedule_type" value="single"/', $html);
        $this->assertStringContainsString('.workflow-dialog :is(input[type="radio"], input[type="checkbox"]){-webkit-appearance:auto;appearance:auto;flex:none;width:16px;height:16px', file_get_contents(public_path('css/workflow-dialogs.css')));
        $this->assertStringNotContainsString('Testing:', file_get_contents(resource_path('views/helper/partials/duty-summary.blade.php')));
        $this->assertStringNotContainsString('Testing:', file_get_contents(public_path('js/helper-duty.js')));
    }

    public function test_calendar_resources_schedule_keep_hooks(): void
    {
        $adviser = $this->adviser();
        $this->helperFor($adviser);

        $calendar = $this->actingAs($adviser->user)->get(route('adviser.calendar'))->assertOk()
            ->assertSee('id="calGrid"', false)->assertSee('id="openEventModal"', false)
            ->assertSee('id="dayPanel"', false)->assertSee('id="eventModal"', false)->getContent();
        $this->assertSame(1, substr_count($calendar, 'data-page-header'));
        $this->assertSame(1, substr_count($calendar, '<h1'));

        $resources = $this->get(route('adviser.resources'))->assertOk()
            ->assertSee('id="openAddModal"', false)->assertSee('id="resourceForm"', false)->assertSee('id="categorySelect"', false)->getContent();
        $this->assertSame(1, substr_count($resources, 'data-page-header'));
        $this->assertSame(1, substr_count($resources, '<h1'));

        // adviser.schedule is served by ModeratorScheduleController (moderator.schedules view); adviser/schedule.blade.php is unrouted.
        $schedule = $this->get(route('adviser.schedule'))->assertOk()
            ->assertSee('id="dutyForm"', false)
            ->assertSee('data-helper-workload', false)->assertSee('data-workload-body', false)->getContent();
        $this->assertSame(1, substr_count($schedule, 'data-page-header'));
    }

    public function test_settings_forms_have_save_bars_and_keep_actions(): void
    {
        $adviser = $this->adviser();

        $html = $this->actingAs($adviser->user)->get(route('adviser.settings'))->assertOk()->getContent();

        foreach (['profile', 'password', 'notifications'] as $form) {
            $this->assertMatchesRegularExpression('#<form[^>]*action="'.preg_quote(route('adviser.settings.'.$form), '#').'"[^>]*>.*?data-save-bar.*?</form>#s', $html);
        }
        foreach (['profile', 'password', 'appearance', 'notifications'] as $tab) {
            $this->assertStringContainsString('data-tab="'.$tab.'"', $html);
            $this->assertStringContainsString('id="section-'.$tab.'"', $html);
        }
        $this->assertStringContainsString('ui-save-bar', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'data-page-header'));
    }

    public function test_notifications_and_concerns_use_page_header(): void
    {
        $adviser = $this->adviser();

        foreach ([route('adviser.notifications'), route('adviser.notifications', ['history' => 'archived']), route('concerns.manage')] as $url) {
            $html = $this->actingAs($adviser->user)->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-page-header'), $url);
            $this->assertSame(1, substr_count($html, '<h1'), $url);
        }

        $admin = \App\Models\User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $html = $this->actingAs($admin)->get(route('concerns.manage'))->assertOk()
            ->assertSee('id="addConcernTitle"', false)->assertSee('id="categoryStatus"', false)->getContent();
        $this->assertSame(1, substr_count($html, 'data-page-header'));
    }

    public function test_dashboard_session_documentation_shows_the_five_most_recent(): void
    {
        $adviser = $this->adviser();
        for ($i = 0; $i < 7; $i++) {
            $this->documentedReport($adviser);
        }

        $this->actingAs($adviser->user)->get(route('adviser.dashboard'))->assertOk()
            ->assertViewHas('pendingEvaluations', fn ($reports) => $reports->count() === 5)
            ->assertSee('View all reviews');
    }

    public function test_resources_grid_shows_at_most_four_cards_per_row(): void
    {
        $adviser = $this->adviser();
        $html = $this->actingAs($adviser->user)->get(route('adviser.resources'))->assertOk()->getContent();

        $this->assertStringContainsString('.adviser-resource-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr));', $html);
        $this->assertStringNotContainsString('minmax(260px, 1fr)', $html);
    }

    public function test_reports_filters_use_a_grid_and_show_dates_only_for_a_custom_range(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser->user);

        $monthly = $this->get(route('adviser.reports'))->assertOk()->getContent();
        $this->assertStringContainsString('class="ui-filter-bar ui-filter-bar--grid"', $monthly);
        $this->assertMatchesRegularExpression('/<div class="ui-field" data-custom-range="data-custom-range" hidden="hidden">\s*<label for="rp-from">/', $monthly);
        $this->assertMatchesRegularExpression('/id="rp-from" name="from" type="date" data-control="date" value="" disabled>/', $monthly);

        $custom = $this->get(route('adviser.reports', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div class="ui-field" data-custom-range="data-custom-range">\s*<label for="rp-from">/', $custom);
        $this->assertStringContainsString('name="from" type="date" data-control="date" value="2026-10-01"', $custom);

        $datesOnly = $this->get(route('adviser.reports', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div class="ui-field" data-custom-range="data-custom-range">\s*<label for="rp-from">/', $datesOnly, 'Applied dates are never hidden.');
    }

    public function test_referral_rows_use_icon_actions_and_tables_do_not_split_words(): void
    {
        $html = file_get_contents(resource_path('views/adviser/referrals.blade.php'));
        $this->assertStringContainsString('<x-ui.icon-button icon="eye" label="View referral"', $html);
        $this->assertStringContainsString('label="Return for revision" tone="danger" onclick="openRejectModal({{ $referral->id }})"', $html);
        $this->assertStringContainsString('onclick="openApproveModal({{ $referral->id }})"', $html);
        $this->assertStringContainsString('> Approve', $html);

        $css = file_get_contents(public_path('css/compass-components.css'));
        $this->assertStringContainsString('.compass-ui .ui-table td { overflow-wrap: break-word; }', $css);
        $this->assertMatchesRegularExpression('/\.ui-badge \{[^}]*white-space: nowrap;/', $css);
    }

    public function test_adviser_kpi_cards_carry_an_icon(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($adviser->user);
        $pages = [
            route('adviser.reports'), route('adviser.reports', ['tab' => 'safety']), route('adviser.resources'),
            route('adviser.helpers'), route('adviser.referrals'), route('adviser.emergencies'), route('adviser.calendar'),
        ];
        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $cards = substr_count($html, 'class="ui-kpi ');
            $this->assertGreaterThan(0, $cards, $url);
            $this->assertSame($cards, substr_count($html, 'class="ui-kpi-icon"'), $url.' has a KPI card without an icon');
        }
    }

    public function test_reports_exports_sit_in_one_export_dropdown(): void
    {
        $adviser = $this->adviser();
        $html = $this->actingAs($adviser->user)->get(route('adviser.reports'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<details class="ui-dropdown"'));
        $this->assertMatchesRegularExpression('/<summary class="btn-secondary ui-dropdown-toggle"[^>]*>.*Export/s', $html);
        $menu = substr($html, strpos($html, '<details class="ui-dropdown"'));
        $menu = substr($menu, 0, strpos($menu, '</details>'));
        $this->assertStringContainsString('format=csv', $menu);
        $this->assertStringContainsString('format=pdf', $menu);
        $this->assertStringContainsString('Export case CSV', $menu);
        $this->assertStringContainsString('Export case PDF', $menu);
    }

    public function test_common_actions_are_icon_buttons_with_tooltips(): void
    {
        $adviser = $this->adviser();
        \App\Models\ConcernCategory::create(['concern_name' => 'Sleep', 'is_active' => true]);
        $live = \App\Models\SelfHelpResource::create(['title' => 'Read calmly', 'description' => 'A guide', 'category' => 'article', 'content' => 'Read slowly.', 'is_published' => true]);
        \App\Models\SelfHelpResource::create(['title' => 'Old guide', 'description' => 'Archived', 'category' => 'article', 'content' => 'Old.', 'is_published' => false])->forceFill(['archived_at' => now()])->save();
        $this->actingAs($adviser->user);

        $concerns = $this->get(route('concerns.manage'))->assertOk()->getContent();
        $this->assertStringContainsString('<summary class="ui-icon-btn" aria-label="Edit category" data-tooltip="Edit category">', $concerns);

        $resources = $this->get(route('adviser.resources'))->assertOk()->getContent();
        $this->assertStringContainsString('class="ui-icon-btn edit-resource"', $resources);
        $this->assertStringContainsString('aria-label="Edit resource"', $resources);
        $this->assertStringContainsString('aria-label="Archive resource"', $resources);
        $this->assertStringContainsString('#archive', $resources);
        $this->assertStringNotContainsString('<x-ui-icon name="trash"', $resources);
        $this->assertSame(1, substr_count($resources, 'aria-label="Archive resource"'), 'An archived resource has no Archive button.');
        $this->assertStringContainsString(route('adviser.resources.destroy', ['id' => $live->id]), $resources);

        $report = $this->documentedReport($adviser, 'evaluated');
        $reports = $this->get(route('adviser.reports'))->assertOk()->getContent();
        $this->assertStringContainsString('aria-label="View documentation"', $reports);
        $this->assertStringContainsString(route('adviser.session.show', $report->session_id), $reports);
    }

    public function test_schedule_duty_form_opens_in_a_dialog_and_rows_use_icons_and_capacity_bars(): void
    {
        $adviser = $this->adviser();
        $html = $this->actingAs($adviser->user)->get(route('adviser.schedule'))->assertOk()->getContent();

        $this->assertStringContainsString('data-dialog-open="dutyDialog"', $html);
        $this->assertMatchesRegularExpression('/<dialog id="dutyDialog" class="workflow-dialog duty-dialog"/', $html);
        $dialog = substr($html, strpos($html, '<dialog id="dutyDialog"'));
        $dialog = substr($dialog, 0, strpos($dialog, '</dialog>'));
        $this->assertStringContainsString('id="dutyForm"', $dialog);
        $this->assertStringContainsString('class="duty-grid duty-grid--single"', $html);

        $view = file_get_contents(resource_path('views/moderator/schedules.blade.php'));
        $this->assertStringContainsString('<x-ui.icon-button icon="edit" label="Edit duty"', $view);
        $this->assertStringContainsString('<x-ui.icon-button icon="trash" label="Remove duty" type="submit" tone="danger"', $view);
        $this->assertStringContainsString('<x-ui.icon-button icon="undo" label="Restore duty" type="submit"', $view);
        $this->assertStringContainsString('class="ui-capacity"', $view);
        $this->assertStringContainsString('data-duty-remove', $view);
        $this->assertStringContainsString('@if($edit || old(\'helper_id\')) data-open-on-load @endif', $view);
    }

    public function test_helper_workload_rows_use_status_badges_and_capacity_bars(): void
    {
        $adviser = $this->adviser();
        $this->helperFor($adviser);
        $html = $this->actingAs($adviser->user)->get(route('adviser.schedule'))->assertOk()->getContent();
        $body = substr($html, strpos($html, 'data-workload-body'));
        $body = substr($body, 0, strpos($body, '</tbody>'));

        $this->assertMatchesRegularExpression('/<td data-label="Current status"[^>]*><span class="ui-badge ui-badge--(green|amber|neutral)">/', $body);
        $this->assertStringContainsString('class="ui-capacity"', $body);

        $js = file_get_contents(public_path('js/helper-workload.js'));
        $this->assertStringContainsString("'ui-badge ui-badge--'", $js);
        $this->assertStringContainsString("'ui-capacity'", $js);
        $this->assertStringNotContainsString('innerHTML = helper', $js);
    }

    public function test_resources_toolbar_badges_and_history_dialog(): void
    {
        $adviser = $this->adviser();
        $res = \App\Models\SelfHelpResource::create(['title' => 'Read calmly', 'description' => 'A guide', 'category' => 'article', 'content' => 'Read slowly.', 'is_published' => false, 'is_featured' => true]);
        $html = $this->actingAs($adviser->user)->get(route('adviser.resources', ['category' => 'article']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select id="resourceCategory" name="category"/', $html);
        $this->assertMatchesRegularExpression('/<option value="article"\s+selected>/', $html);
        $this->assertStringNotContainsString('category-pill', $html);
        $this->assertStringContainsString('ui-badge--neutral">Unpublished</span>', $html);
        $this->assertStringContainsString('ui-badge--amber">Featured</span>', $html);
        $this->assertStringContainsString('class="resource-card-foot"', $html);
        $this->assertStringContainsString('data-dialog-open="history-'.$res->id.'"', $html);
        $this->assertMatchesRegularExpression('/<dialog id="history-'.$res->id.'" class="workflow-dialog"/', $html);
        $this->assertStringNotContainsString('<details class="resource-history">', $html);
    }

    public function test_resources_split_into_current_and_archived_tabs(): void
    {
        $adviser = $this->adviser();
        \App\Models\SelfHelpResource::create(['title' => 'Still current', 'description' => 'A guide', 'category' => 'article', 'content' => 'Read.', 'is_published' => true]);
        $old = \App\Models\SelfHelpResource::create(['title' => 'Old leaflet', 'description' => 'A guide', 'category' => 'article', 'content' => 'Read.', 'is_published' => false]);
        $old->forceFill(['archived_at' => now()])->save();

        $current = $this->actingAs($adviser->user)->get(route('adviser.resources'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="ui-tab[^"]*is-active"[^>]*aria-current="page"[^>]*>\s*Current/', $current);
        $this->assertStringContainsString('Still current', $current);
        $this->assertStringNotContainsString('Old leaflet', $current);
        $this->assertStringContainsString(route('adviser.resources', ['view' => 'archived']), $current);

        $archived = $this->get(route('adviser.resources', ['view' => 'archived']))->assertOk()->getContent();
        $this->assertStringContainsString('Old leaflet', $archived);
        $this->assertStringNotContainsString('Still current', $archived);
        $this->assertStringContainsString('<input type="hidden" name="view" value="archived">', $archived, 'Search keeps the tab.');
        $this->get(route('adviser.resources', ['view' => 'bogus']))->assertSessionHasErrors('view');
    }

    public function test_areas_of_concern_add_form_opens_in_a_dialog_and_rows_can_be_searched(): void
    {
        $adviser = $this->adviser();
        \App\Models\ConcernCategory::create(['concern_name' => 'AAA Sleep', 'description' => 'Rest problems', 'is_active' => true]);
        $html = $this->actingAs($adviser->user)->get(route('concerns.manage'))->assertOk()->getContent();

        $this->assertStringContainsString('data-dialog-open="addConcernDialog"', $html);
        $this->assertMatchesRegularExpression('/<dialog id="addConcernDialog"[^>]*aria-labelledby="addConcernTitle"/', $html);
        $dialog = substr($html, strpos($html, '<dialog id="addConcernDialog"'));
        $dialog = substr($dialog, 0, strpos($dialog, '</dialog>'));
        $this->assertStringContainsString('action="'.route('concerns.store').'"', $dialog);
        $this->assertStringContainsString('id="newConcernName"', $dialog);
        $this->assertStringContainsString('id="newConcernDescription"', $dialog);

        $this->assertMatchesRegularExpression('/<input type="search" id="concernSearch"(?![^>]*\bname=)[^>]*>/', $html);
        $this->assertStringContainsString('data-concern-search="aaa sleep rest problems"', $html);
    }

    public function test_concern_add_errors_reopen_the_dialog(): void
    {
        $adviser = $this->adviser();
        $html = $this->actingAs($adviser->user)->from(route('concerns.manage'))
            ->followingRedirects()->post(route('concerns.store'), ['concern_name' => '', 'is_active' => 1, 'concern_form' => 'add'])->getContent();

        $this->assertMatchesRegularExpression('/<dialog id="addConcernDialog"[^>]*data-open-on-load/', $html);
    }

    public function test_concern_without_description_shows_a_muted_dash(): void
    {
        $adviser = $this->adviser();
        \App\Models\ConcernCategory::create(['concern_name' => 'Sleep', 'is_active' => true]);
        \App\Models\ConcernCategory::create(['concern_name' => 'Exams', 'description' => 'Test anxiety', 'is_active' => true]);

        $html = $this->actingAs($adviser->user)->get(route('concerns.manage'))->assertOk()->getContent();

        $this->assertStringNotContainsString('>No description<', $html);
        $this->assertStringContainsString('class="ui-muted-dash" aria-label="No description">—</span>', $html);
        $this->assertStringContainsString('Test anxiety', $html);
    }

    public function test_training_still_renders_for_helper(): void
    {
        $adviser = $this->adviser();
        $helper = $this->helperFor($adviser);

        $html = $this->actingAs($helper->user)->get(route('helper.training'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-page-header'));
        $this->assertSame(1, substr_count($html, '<h1'));

        $html = $this->actingAs($adviser->user)->get(route('adviser.training'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-page-header'));
    }

    public function test_transcript_badge_is_placed_in_the_summary_grid_and_card_grids_fit_320px(): void
    {
        $refine = file_get_contents(public_path('css/adviser-refinement.css'));
        $this->assertStringContainsString('.at-record summary>.ui-badge{justify-self:start}', $refine);
        $this->assertMatchesRegularExpression('/@media\(max-width:768px\)\{[^\n]*\.at-record summary>\.ui-badge\{grid-column:2;grid-row:1;justify-self:end\}/', $refine);

        $components = file_get_contents(public_path('css/compass-components.css'));
        $this->assertStringContainsString('minmax(min(260px, 100%), 1fr)', $components);
        $this->assertStringContainsString('minmax(min(300px, 100%), 1fr)', $components);
        $this->assertStringNotContainsString('minmax(300px, 1fr)', $components);
    }
}
