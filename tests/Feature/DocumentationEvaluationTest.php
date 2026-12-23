<?php

namespace Tests\Feature;

use App\Models\Helper;
use App\Models\HelperCompetencyHistory;
use App\Models\HelperSpecialty;
use App\Models\Notification;
use App\Models\SessionReport;
use App\Services\HelperMatchingService;
use App\Support\DocumentationGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAdviserWorld;
use Tests\TestCase;

/** Panel, Dec 23: correction log, documentation guidance, Close review, competency average and latest, and matching. */
class DocumentationEvaluationTest extends TestCase
{
    use BuildsAdviserWorld;
    use RefreshDatabase;

    private function notes(array $overrides = []): array
    {
        return array_replace([
            'session_summary' => 'We talked about exam stress and made a study plan together.',
            'observations' => 'The Seeker wrote short replies at first, then said they felt calmer after the plan.',
            'actions_taken' => 'Listened, summarised their worries and shared the study-skills guide.',
            'session_result' => 'stable',
            'personal_reflection' => 'I listened without interrupting and summarised before advising. Next time I will ask an open question earlier in the session.',
            'skills_applied' => ['active_listening'],
        ], $overrides);
    }

    private function scores(): array
    {
        return ['active_listening' => 4, 'empathy' => 4, 'respect_professionalism' => 4, 'ethical_practices' => 4, 'referral_accuracy' => 4, 'recommended_action' => 'Continue current practice'];
    }

    public function test_observations_and_reflection_need_full_sentences_within_the_limits(): void
    {
        $report = $this->documentedReport($this->adviser());
        $helper = $report->session->helper;
        $report->update(['session_summary' => null, 'personal_reflection' => null]);

        $this->actingAs($helper->user)->get(route('helper.session.notes', $report->session_id))->assertOk()
            ->assertSee(DocumentationGuide::FIELDS['observations']['sample'])->assertSee('See a sample answer')
            ->assertSee('minlength="50"', false)->assertSee('minlength="100"', false)->assertSee('data-char-counter', false)
            ->assertSee('Write 100 to 2000 characters.');

        $this->post(route('helper.session.notes.store', $report->session_id), $this->notes(['observations' => 'Calm.', 'personal_reflection' => 'Went well.']))
            ->assertSessionHasErrors(['observations' => 'Write at least 50 characters in observations, in full sentences.',
                'personal_reflection' => 'Write at least 100 characters in personal reflection, in full sentences.']);
        $this->post(route('helper.session.notes.store', $report->session_id), $this->notes(['observations' => str_repeat('a', 2001)]))
            ->assertSessionHasErrors(['observations' => 'Observations can be at most 2000 characters.']);
        $this->post(route('helper.session.notes.store', $report->session_id), $this->notes())->assertSessionHasNoErrors();
    }

    public function test_the_correction_log_shows_field_before_after_editor_date_and_reason(): void
    {
        $adviser = $this->adviser();
        $report = $this->documentedReport($adviser);
        $helper = $report->session->helper;
        $helper->user->update(['name' => 'Rina Helper']);
        $report->update(['session_summary' => null, 'personal_reflection' => null]);
        $this->actingAs($helper->user)->post(route('helper.session.notes.store', $report->session_id), $this->notes())->assertSessionHasNoErrors();

        $this->post(route('helper.session.notes.store', $report->session_id), $this->notes(['session_summary' => 'We talked about exam stress, sleep, and a study plan.']))
            ->assertSessionHasErrors('correction_reason');
        $this->post(route('helper.session.notes.store', $report->session_id), $this->notes(['session_summary' => 'We talked about exam stress, sleep, and a study plan.',
            'correction_reason' => 'I left out the sleep problem.']))->assertSessionHasNoErrors();

        $this->get(route('helper.session.notes', $report->session_id))->assertOk()
            ->assertSee('Correction log')->assertSeeInOrder(['Rina Helper', 'corrected this on', 'I left out the sleep problem.', 'Field', 'Before', 'After',
                'Session summary', 'We talked about exam stress and made a study plan together.', 'We talked about exam stress, sleep, and a study plan.'])
            ->assertDontSee('<th scope="row">Observations</th>', false);
        $this->actingAs($adviser->user)->get(route('adviser.session.show', $report->session_id))->assertOk()
            ->assertSee('Correction log')->assertSee('I left out the sleep problem.')->assertSee('We talked about exam stress, sleep, and a study plan.');
    }

    public function test_the_adviser_closes_the_review_and_it_can_no_longer_change(): void
    {
        $adviser = $this->adviser();
        $report = $this->documentedReport($adviser);
        $helper = $report->session->helper;

        $this->actingAs($adviser->user)->get(route('adviser.evaluate', $report->id))->assertOk()->assertDontSee('Final remark');
        $this->post(route('adviser.evaluate.close', $report->id), ['review_result' => 'satisfactory', 'review_closing_comment' => 'Good listening and a clear plan for the Seeker.'])
            ->assertSessionHasErrors(['review_result' => 'Evaluate the session before closing the review.']);

        $this->post(route('adviser.evaluate.store', $report->id), $this->scores())->assertSessionHasNoErrors();
        $this->get(route('adviser.evaluate', $report->id))->assertSee('Close review')->assertSee('Final remark')->assertSee('Needs improvement');
        $this->post(route('adviser.evaluate.close', $report->id), ['review_result' => 'satisfactory', 'review_closing_comment' => 'Too short'])
            ->assertSessionHasErrors(['review_closing_comment' => 'Write at least 20 characters so the Helper knows why.']);
        $this->post(route('adviser.evaluate.close', $report->id), ['review_result' => 'satisfactory', 'review_closing_comment' => 'Good listening and a clear plan for the Seeker.'])
            ->assertRedirect(route('adviser.evaluate', $report->id))->assertSessionHas('success', 'Review closed: Satisfactory. The Helper was told.');

        $report->refresh();
        $this->assertTrue($report->reviewClosed());
        $this->assertSame('satisfactory', $report->review_result);
        $this->assertSame($adviser->user_account_id, $report->review_closed_by);
        $this->assertTrue(Notification::where('user_account_id', $helper->user_account_id)->where('title', 'Review closed: Satisfactory')->exists());
        $this->get(route('adviser.evaluate', $report->id))->assertSee('Review closed')->assertSee('Good listening and a clear plan for the Seeker.')
            ->assertDontSee('Submit Evaluation');

        // The second close and any later change get a plain message.
        $this->post(route('adviser.evaluate.close', $report->id), ['review_result' => 'needs_improvement', 'review_closing_comment' => 'Trying to close it a second time.'])
            ->assertSessionHasErrors(['review_result' => $adviser->user->name.' already closed this review.']);
        $this->post(route('adviser.evaluate.store', $report->id), $this->scores() + ['correction_reason' => 'Changing my mind after closing.'])
            ->assertRedirect(route('adviser.evaluate', $report->id))->assertSessionHas('info', 'This review is closed, so it can no longer be changed.');
        $this->actingAs($helper->user)->post(route('helper.session.notes.store', $report->session_id), $this->notes(['correction_reason' => 'One more fix.']))
            ->assertSessionHasErrors(['correction_reason' => 'This review is closed, so it can no longer be changed.']);
        $this->get(route('helper.session.notes', $report->session_id))->assertSee('Review closed: Satisfactory')->assertSee('Good listening and a clear plan for the Seeker.');
        $this->assertSame(1, HelperCompetencyHistory::where('report_id', $report->id)->count());
    }

    public function test_only_the_helpers_adviser_can_close_the_review(): void
    {
        $report = $this->documentedReport($this->adviser());
        HelperCompetencyHistory::forceCreate(['report_id' => $report->id, 'helper_id' => $report->session->helper_id, 'adviser_id' => $report->session->helper->adviser_id,
            'overall_score' => 4, 'competency_level' => 'proficient', 'evaluation_date' => now()]);
        $other = $this->adviser();
        $this->actingAs($other->user)->post(route('adviser.evaluate.close', $report->id), ['review_result' => 'satisfactory', 'review_closing_comment' => 'Not my Helper, should not work.'])
            ->assertForbidden();
        $this->assertFalse($report->fresh()->reviewClosed());
    }

    public function test_helper_lists_show_the_competency_average_and_the_latest(): void
    {
        $adviser = $this->adviser();
        $helper = $this->helperFor($adviser);
        foreach ([[3.0, '2026-10-01'], [4.0, '2026-11-01'], [80, '2026-12-01']] as [$score, $date]) {
            HelperCompetencyHistory::forceCreate(['helper_id' => $helper->id, 'adviser_id' => $adviser->id, 'overall_score' => $score, 'competency_level' => 'proficient', 'evaluation_date' => $date]);
        }
        // 80 out of 100 is 4.00 on the 1-5 scale: average (3 + 4 + 4) / 3.
        $this->actingAs($adviser->user)->get(route('adviser.helpers'))->assertOk()
            ->assertSee('Competency (1-5)')->assertSee('Average 3.67')->assertSee('(3 evaluations)', false)->assertSee('Latest 4.00');
        $this->get(route('adviser.helper.show', $helper->id))->assertOk()->assertSee('Average 3.67')->assertSee('Latest 4.00');
    }

    public function test_the_highest_competency_gets_the_seeker_and_specialty_only_breaks_ties(): void
    {
        $adviser = $this->adviser();
        $strong = $this->helperFor($adviser);
        $specialist = $this->helperFor($adviser);
        $tied = $this->helperFor($adviser);
        foreach ([[$strong, [5, 4]], [$specialist, [3]], [$tied, [3]]] as [$helper, $scores]) {
            foreach ($scores as $score) {
                HelperCompetencyHistory::forceCreate(['helper_id' => $helper->id, 'adviser_id' => $adviser->id, 'overall_score' => $score, 'competency_level' => 'proficient', 'evaluation_date' => now()]);
            }
            $helper->update(['competency_score' => end($scores)]);
        }
        HelperSpecialty::create(['helper_id' => $specialist->id, 'category' => 'Academic stress']);

        $rank = new \ReflectionMethod(HelperMatchingService::class, 'rankHelpers');
        $ranked = $rank->invoke(app(HelperMatchingService::class), Helper::whereIn('id', [$tied->id, $specialist->id, $strong->id])->get(), 'low', 'Academic stress', 'english');

        // The strong Helper's latest score is lower (4) but their average (4.5) is the highest.
        $this->assertSame([$strong->id, $specialist->id, $tied->id], $ranked->pluck('id')->all());
        $this->assertSame(4.5, $ranked->first()->ranking_competency);
    }
}
