<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\Adviser;
use App\Models\HelperCompetencyHistory;
use App\Models\HelperHelpRequest;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Message;
use App\Models\Moderator;
use App\Models\ModeratorDuty;
use App\Models\ModeratorGuidanceNote;
use App\Models\ModeratorPairing;
use App\Models\Notification;
use App\Models\Session;
use App\Models\SessionCoachNote;
use App\Models\SessionReport;
use App\Models\SessionTakeover;
use App\Models\User;
use App\Services\ModeratorDuties;
use App\Services\ModeratorPairings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Panel, Dec 23: the Moderator role - duty days, pairing, help requests, chat takeover, guidance and evaluation. */
class ModeratorRoleTest extends TestCase
{
    use RefreshDatabase;

    private Adviser $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([MessageSent::class]);
        $this->travelTo(Carbon::parse('2026-10-15 19:00', 'Asia/Manila'));
        $adviserUser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $this->adviser = Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => $adviserUser->email]);
    }

    private function moderator(string $first): Moderator
    {
        $user = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        return Moderator::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Mod', 'email' => $user->email, 'status' => 'available'])->load('user');
    }

    private function helper(string $first = 'Lia'): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);

        return Helper::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Helper', 'email' => $user->email, 'adviser_id' => $this->adviser->id])->load('user');
    }

    private function liveSession(Helper $helper, string $type = 'chat', string $status = 'active'): Session
    {
        $seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'QuietRiver'.$seekerUser->id]);

        return Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'risk_level' => 'low', 'session_type' => $type, 'session_status' => $status,
            'helper_accepted_at' => now()->subMinutes(20), 'start_time' => now()->subMinutes(20), 'created_date' => now()->subMinutes(25),
            'end_time' => $status === 'active' ? null : now()->subMinutes(5)]);
    }

    private function pair(Helper $helper, Moderator $moderator, string $endsOn = '2027-03-31'): ModeratorPairing
    {
        return app(ModeratorPairings::class)->pair($helper, $moderator, '2nd Semester 2026-2027', $endsOn);
    }

    private function duty(Moderator $moderator, string $start = '18:00', string $end = '23:00'): ModeratorDuty
    {
        return app(ModeratorDuties::class)->schedule($moderator, '2026-10-15', $start, $end);
    }

    private function scores(): array
    {
        return ['active_listening' => 4, 'empathy' => 4, 'respect_professionalism' => 5, 'ethical_practices' => 4, 'referral_accuracy' => 3,
            'recommended_action' => 'Continue current practice', 'strengths' => 'Listening', 'improvement_areas' => 'Summaries'];
    }

    public function test_a_moderator_has_at_most_ten_helpers_and_a_helper_has_one_moderator(): void
    {
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $this->actingAs($nina->user);
        $helpers = collect(range(1, 11))->map(fn ($i) => $this->helper('H'.$i));
        foreach ($helpers->take(10) as $helper) {
            $this->post(route('moderator.pairings.store'), ['helper_id' => $helper->id, 'moderator_id' => $nina->id, 'semester' => '2nd Semester', 'ends_on' => '2027-03-31'])
                ->assertSessionHasNoErrors();
        }
        $this->post(route('moderator.pairings.store'), ['helper_id' => $helpers[10]->id, 'moderator_id' => $nina->id, 'semester' => '2nd Semester', 'ends_on' => '2027-03-31'])
            ->assertSessionHasErrors(['moderator_id' => 'Nina Mod already has 10 Helpers, the most a Moderator can have.']);
        $this->post(route('moderator.pairings.store'), ['helper_id' => $helpers[0]->id, 'moderator_id' => $omar->id, 'semester' => '2nd Semester', 'ends_on' => '2027-03-31'])
            ->assertSessionHasErrors(['helper_id' => 'H1 Helper is already paired with Nina Mod. End that pairing first.']);
        $this->assertSame(10, ModeratorPairing::current()->count());

        // Advisers see the pairings, read-only.
        $this->actingAs($this->adviser->user)->get(route('adviser.moderators'))->assertOk()->assertSee('10 of 10')->assertDontSee('moderator/pairings');
    }

    public function test_pairings_end_at_the_semester_end_or_when_an_account_is_deactivated(): void
    {
        $nina = $this->moderator('Nina');
        $ending = $this->pair($this->helper('Ana'), $nina, '2026-10-15');
        $leaving = $this->helper('Ben');
        $kept = $this->pair($this->helper('Cy'), $nina);
        $this->pair($leaving, $nina);
        $leaving->user->update(['is_active' => false]);

        $this->travelTo(Carbon::parse('2026-10-16 00:30', 'Asia/Manila'));
        $this->assertSame(2, app(ModeratorPairings::class)->endStale());
        $this->assertSame('Semester ended', $ending->fresh()->end_reason);
        $this->assertNull($ending->fresh()->active_helper_id);
        $this->assertNotNull($kept->fresh()->active_helper_id);
        // The Helper can be paired again for the next semester.
        $this->pair($ending->helper, $this->moderator('Omar'));
        $this->assertSame(2, ModeratorPairing::current()->count());
    }

    public function test_duty_days_absence_and_cover_decide_who_answers_a_helper(): void
    {
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $pia = $this->moderator('Pia');
        $helper = $this->helper();
        $this->pair($helper, $nina);

        $this->actingAs($nina->user)->post(route('moderator.duties.store'), ['moderator_id' => $nina->id, 'date' => '2026-10-15', 'shift_start' => '18:00', 'shift_end' => '23:00'])
            ->assertSessionHasNoErrors();
        $this->post(route('moderator.duties.store'), ['moderator_id' => $nina->id, 'date' => '2026-10-15', 'shift_start' => '08:00', 'shift_end' => '12:00'])
            ->assertSessionHasErrors(['date' => 'Nina Mod already has a duty on that day. Edit that duty instead.']);
        $this->duty($pia);
        $this->get(route('moderator.schedules'))->assertOk()->assertSee('Moderator duty')->assertSee('Nina Mod')->assertSee('6:00 PM to 11:00 PM');

        $this->assertSame([$nina->id], app(ModeratorDuties::class)->responsibleFor($helper)->pluck('id')->all());

        $duty = ModeratorDuty::where('moderator_id', $nina->id)->firstOrFail();
        $this->post(route('moderator.duties.absent', $duty), ['cover_moderator_id' => $omar->id, 'absence_note' => 'Exam week'])->assertSessionHasNoErrors();
        $this->assertSame([$omar->id], app(ModeratorDuties::class)->responsibleFor($helper)->pluck('id')->all());
        $this->assertTrue(Notification::where('user_account_id', $omar->user_account_id)->exists());

        // Without a cover, the Moderators on duty take the Helper.
        $duty->fresh()->update(['cover_moderator_id' => null]);
        $this->assertSame([$pia->id], app(ModeratorDuties::class)->responsibleFor($helper)->pluck('id')->all());
    }

    public function test_a_helper_asks_for_help_once_and_the_first_moderator_to_answer_takes_it(): void
    {
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $helper = $this->helper();
        $this->pair($helper, $nina);
        $this->duty($nina);
        $session = $this->liveSession($helper);

        $this->actingAs($helper->user)->postJson(route('helper.chat.ask-help', $session->id), ['message' => 'Seeker went quiet'])->assertOk();
        $this->postJson(route('helper.chat.ask-help', $session->id))->assertOk();
        $this->assertSame(1, HelperHelpRequest::count());
        $alert = Notification::where('user_account_id', $nina->user_account_id)->where('title', 'Lia Helper asked for help')->firstOrFail();
        $this->assertSame('/moderator/live/'.$session->id, $alert->link);
        $this->assertFalse(Notification::where('user_account_id', $omar->user_account_id)->where('title', 'Lia Helper asked for help')->exists());

        $this->actingAs($nina->user)->postJson(route('moderator.live.help.answer', $session->id))->assertOk();
        $this->actingAs($omar->user)->postJson(route('moderator.live.help.answer', $session->id))
            ->assertStatus(422)->assertJsonFragment(['help' => ['Nina Mod already answered this request.']]);
        $this->actingAs($helper->user)->getJson(route('helper.chat.coach-notes', $session->id))->assertOk()
            ->assertJsonPath('help.open', false)->assertJsonPath('help.answered_by', 'Nina Mod');
    }

    public function test_a_takeover_keeps_the_helper_name_for_the_seeker_and_records_the_real_sender(): void
    {
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $helper = $this->helper();
        $session = $this->liveSession($helper);

        $this->actingAs($nina->user)->postJson(route('moderator.live.takeover', $session->id), ['reason' => 'Seeker is escalating, stepping in'])->assertOk();
        $this->actingAs($omar->user)->postJson(route('moderator.live.takeover', $session->id), ['reason' => 'I can take this one as well'])
            ->assertStatus(422)->assertJsonFragment(['reason' => ['Nina Mod is already continuing this chat.']]);
        $this->assertSame(1, SessionTakeover::count());

        // The Helper reads along; both send paths refuse while the Moderator continues.
        $this->actingAs($helper->user)->postJson(route('chat.send'), ['session_id' => $session->id, 'message' => 'Hello?'])
            ->assertStatus(409)->assertJsonFragment(['error' => 'Nina Mod is continuing this chat. You can read along; they will hand it back to you.']);
        $this->postJson(route('helper.session.chat.send', $session->id), ['message' => 'Hello?'])->assertStatus(409);
        $this->getJson(route('helper.chat.coach-notes', $session->id))->assertJsonPath('takeover.moderator', 'Nina Mod');

        $this->actingAs($omar->user)->postJson(route('moderator.live.takeover.send', $session->id), ['message' => 'Not mine'])->assertStatus(422);
        $this->actingAs($nina->user)->postJson(route('moderator.live.takeover.send', $session->id), ['message' => 'I am here with you.'])->assertOk();
        $message = Message::where('message_text', 'I am here with you.')->firstOrFail();
        $this->assertSame('helper', $message->sender);
        $this->assertSame($nina->user_account_id, $message->sender_id);
        Event::assertDispatched(MessageSent::class);

        // The Seeker sees the Helper's name and id; no Moderator is shown.
        $seekerUser = $session->seeker->user;
        $payload = collect($this->actingAs($seekerUser)->getJson(route('chat.messages', $session->id))->assertOk()->json('messages'))->firstWhere('message', 'I am here with you.');
        $this->assertSame($helper->user_account_id, $payload['sender_id']);
        $this->assertSame($helper->public_alias, $payload['sender_name']);
        $this->assertStringNotContainsString('Nina', json_encode($payload));

        $this->actingAs($nina->user)->postJson(route('moderator.live.handback', $session->id))->assertOk();
        $this->assertNull(SessionTakeover::first()->active_session_id);
        $this->actingAs($helper->user)->postJson(route('chat.send'), ['session_id' => $session->id, 'message' => 'Thanks, I am back.'])->assertSuccessful();
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderator_chat_takeover_started']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderator_chat_takeover_ended']);
    }

    public function test_calls_are_listen_and_guide_only(): void
    {
        $nina = $this->moderator('Nina');
        $session = $this->liveSession($this->helper(), 'voice');
        $this->actingAs($nina->user)->postJson(route('moderator.live.takeover', $session->id), ['reason' => 'Trying to take over a call'])
            ->assertStatus(422)->assertJsonFragment(['reason' => ['In a call, listen and guide the Helper instead. Calls cannot be taken over.']]);
        $this->assertSame(0, SessionTakeover::count());

        $this->postJson(route('moderator.live.guide', $session->id), ['note' => 'Slow down and reflect what you hear.'])->assertOk();
        $note = SessionCoachNote::firstOrFail();
        $this->assertSame($nina->id, $note->moderator_id);
        $this->assertNull($note->adviser_id);
        $this->actingAs($session->helper->user)->getJson(route('helper.chat.coach-notes', $session->id))->assertOk()
            ->assertJsonFragment(['note' => 'Slow down and reflect what you hear.']);
    }

    public function test_guidance_notes_are_private_to_the_moderator_and_encrypted(): void
    {
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $helper = $this->helper();
        $this->pair($helper, $nina);

        $this->actingAs($nina->user)->post(route('moderator.guidance.store', $helper), ['body' => 'Practise open questions next duty.'])->assertSessionHasNoErrors();
        $this->assertNotSame('Practise open questions next duty.', DB::table('moderator_guidance_notes')->value('body'));
        $this->assertSame('Practise open questions next duty.', ModeratorGuidanceNote::first()->body);
        $this->get(route('moderator.my-helpers'))->assertOk()->assertSee('Practise open questions next duty.');

        $this->actingAs($omar->user)->post(route('moderator.guidance.store', $helper), ['body' => 'Someone else note'])->assertForbidden();
        $this->get(route('moderator.my-helpers'))->assertOk()->assertDontSee('Practise open questions next duty.');
    }

    public function test_the_paired_moderator_evaluates_until_their_duty_ends_then_the_adviser_does(): void
    {
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $helper = $this->helper();
        $this->pair($helper, $nina);
        $this->duty($nina);
        $report = SessionReport::create(['session_id' => $this->liveSession($helper, 'chat', 'completed')->id, 'session_summary' => 'Listened and summarised.', 'personal_reflection' => 'Ask fewer closed questions.']);

        // Before the duty ends the Adviser waits.
        $this->actingAs($this->adviser->user)->get(route('adviser.evaluate', $report->id))->assertRedirect(route('adviser.evaluations'));
        $this->post(route('adviser.evaluate.store', $report->id), $this->scores())->assertRedirect();
        $this->assertSame(0, HelperCompetencyHistory::count());
        $this->get(route('adviser.evaluations'))->assertOk()->assertSee('Nina Mod (Moderator) evaluates this session until Oct 15, 11:00 PM PHT.');

        // Only the paired Moderator evaluates.
        $this->actingAs($omar->user)->post(route('moderator.evaluate.store', $report->id), $this->scores())->assertRedirect(route('moderator.my-helpers'));
        $this->assertSame(0, HelperCompetencyHistory::count());
        $this->actingAs($nina->user)->get(route('moderator.my-helpers'))->assertOk()->assertSee(route('moderator.evaluate', $report->id), false);
        $this->get(route('moderator.evaluate', $report->id))->assertOk();
        $this->post(route('moderator.evaluate.store', $report->id), $this->scores())->assertSessionHas('success');
        $evaluation = HelperCompetencyHistory::firstOrFail();
        $this->assertSame('moderator', $evaluation->evaluator_role);
        $this->assertSame($nina->user_account_id, $evaluation->evaluator_user_id);
        $this->assertSame($this->adviser->id, $evaluation->adviser_id);
        $this->post(route('moderator.evaluate.store', $report->id), $this->scores())->assertSessionHas('info');
        $this->assertSame(1, HelperCompetencyHistory::count());

        // After the duty ends without an evaluation, the Adviser evaluates.
        $late = SessionReport::create(['session_id' => $this->liveSession($helper, 'chat', 'completed')->id, 'session_summary' => 'Second session.', 'personal_reflection' => 'Reflection.']);
        $this->travelTo(Carbon::parse('2026-10-15 23:05', 'Asia/Manila'));
        $this->actingAs($nina->user)->post(route('moderator.evaluate.store', $late->id), $this->scores())->assertSessionHas('info');
        $this->actingAs($this->adviser->user)->post(route('adviser.evaluate.store', $late->id), $this->scores())->assertRedirect(route('adviser.evaluations'));
        $this->assertSame('adviser', HelperCompetencyHistory::where('report_id', $late->id)->value('evaluator_role'));
    }

    public function test_the_live_page_shows_help_guide_and_takeover_controls(): void
    {
        $nina = $this->moderator('Nina');
        $helper = $this->helper();
        $this->pair($helper, $nina);
        $session = $this->liveSession($helper);
        $this->actingAs($helper->user)->postJson(route('helper.chat.ask-help', $session->id), ['message' => 'Need a hand'])->assertOk();

        $this->actingAs($nina->user)->get(route('moderator.live.show', $session->id))->assertOk()
            ->assertSee('Lia Helper asked for help')->assertSee(route('moderator.live.help.answer', $session->id), false)
            ->assertSee(route('moderator.live.guide', $session->id), false)->assertSee(route('moderator.live.takeover', $session->id), false);
        $this->postJson(route('moderator.live.takeover', $session->id), ['reason' => 'Stepping in to keep it safe'])->assertOk();
        $this->get(route('moderator.live.show', $session->id))->assertOk()->assertSee('You are continuing this chat.')
            ->assertSee(route('moderator.live.handback', $session->id), false);
        $this->assertSame(0, HelperHelpRequest::whereNotNull('active_session_id')->count());
    }
}
