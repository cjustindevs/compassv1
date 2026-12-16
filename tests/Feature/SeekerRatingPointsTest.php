<?php

namespace Tests\Feature;

use App\Models\HelpSeeker;
use App\Models\HelpSeekerEvaluation;
use App\Models\Session;
use App\Models\User;
use App\Services\AdviserAnalytics;
use App\Services\EvaluationInstrument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A Seeker's session rating is the plain average of five answers worth 5, 4, 3, 2 and 1 points (best first).
 * overall_score keeps the 1-10 storage scale, set so every page's 1-5 conversion shows exactly that average.
 */
class SeekerRatingPointsTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    private const EXAMPLE = ['helpfulness_score' => 'Very Helpful', 'comfort_score' => 'Comfortable', 'feeling_after_score' => 'Slightly Better',
        'understood_score' => 'Yes', 'reuse_score' => 'Probably'];

    public function test_the_rating_is_the_average_of_the_answer_points(): void
    {
        $this->assertSame(8.65, EvaluationInstrument::overall(self::EXAMPLE));
        $this->assertSame(4.4, AdviserAnalytics::rating(EvaluationInstrument::overall(self::EXAMPLE)));

        $second = array_map(fn ($choices) => $choices[1], EvaluationInstrument::OPTIONS);
        $third = array_map(fn ($choices) => $choices[2], EvaluationInstrument::OPTIONS);
        $best = array_map(fn ($choices) => $choices[0], EvaluationInstrument::OPTIONS);
        $worst = array_map(fn ($choices) => $choices[4], EvaluationInstrument::OPTIONS);
        $this->assertSame(4.0, AdviserAnalytics::rating(EvaluationInstrument::overall($second)));
        $this->assertSame(3.0, AdviserAnalytics::rating(EvaluationInstrument::overall($third)));
        $this->assertSame(5.0, AdviserAnalytics::rating(EvaluationInstrument::overall($best)));
        $this->assertSame(1.0, AdviserAnalytics::rating(EvaluationInstrument::overall($worst)));
    }

    public function test_a_submitted_form_saves_the_points_average(): void
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Rater', 'age' => 20, 'gender' => 'prefer-not-to-say']);
        $this->consentFixture($user);
        $session = Session::create(['seeker_id' => $seeker->id, 'session_type' => 'chat', 'session_status' => Session::STATUS_COMPLETED,
            'risk_level' => 'low', 'start_time' => now()->subMinutes(20), 'end_time' => now(), 'duration' => 20, 'created_date' => now(), 'completion_status' => 'completed']);

        $this->actingAs($user)->withSession(['session_id' => $session->id])
            ->post(route('session.evaluation.process'), ['session_id' => $session->id] + self::EXAMPLE)->assertSessionHasNoErrors();

        $evaluation = $session->fresh()->evaluation;
        $this->assertEquals(8.65, $evaluation->overall_score);
        $this->assertSame(4.4, AdviserAnalytics::rating($evaluation->overall_score));
        $this->actingAs($user->fresh())->get(route('seeker.dashboard'))->assertOk()->assertSee('4.4 / 5');
        $this->actingAs($user->fresh())->get(route('profile.show'))->assertOk()->assertSee('4.4');
    }

    public function test_existing_ratings_are_recalculated_from_their_saved_answers(): void
    {
        $session = Session::create(['seeker_id' => HelpSeeker::create(['user_account_id' => User::factory()->create(['role' => 'seeker'])->id,
            'generated_alias' => 'Old', 'age' => 20, 'gender' => 'prefer-not-to-say'])->id, 'session_type' => 'chat',
            'session_status' => Session::STATUS_COMPLETED, 'risk_level' => 'low', 'created_date' => now()]);
        // Saved the old way: 10, 8, 8, 10, 8 averaged to 8.8 (shown as 4.47).
        $old = HelpSeekerEvaluation::create(['session_id' => $session->id, 'answers' => self::EXAMPLE, 'instrument_version' => EvaluationInstrument::VERSION,
            'helpfulness_score' => 10, 'comfort_score' => 8, 'feeling_after_score' => 8, 'understood_score' => 10, 'reuse_score' => 8, 'overall_score' => 8.8, 'submitted_at' => now()]);
        $noAnswers = HelpSeekerEvaluation::create(['session_id' => Session::create(['seeker_id' => $session->seeker_id, 'session_type' => 'chat',
            'session_status' => Session::STATUS_COMPLETED, 'risk_level' => 'low', 'created_date' => now()])->id, 'overall_score' => 7.0, 'submitted_at' => now()]);

        (require database_path('migrations/2026_12_16_000004_seeker_rating_points_average.php'))->up();

        $this->assertEquals(8.65, $old->fresh()->overall_score);
        $this->assertEquals(7.0, $noAnswers->fresh()->overall_score);
        $this->assertEquals(8.65, (float) DB::table('help_seeker_evaluations')->where('id', $old->id)->value('overall_score'));
    }
}
