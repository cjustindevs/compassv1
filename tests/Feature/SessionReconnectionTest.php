<?php

namespace Tests\Feature;

use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Session;
use App\Models\SessionReconnection;
use App\Models\User;
use App\Services\SessionDurationService;
use App\Services\SessionReconnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeekerWorkflowFixtures;
use Tests\TestCase;

class SessionReconnectionTest extends TestCase
{
    use RefreshDatabase;
    use SeekerWorkflowFixtures;

    private Session $session;

    private User $helperUser;

    private User $seekerUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfDay()->addHours(11));
        config(['app.relax_duty_hours' => false, 'app.enforce_duty_hours' => false]);
        $this->helperUser = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $this->helperUser->id, 'email' => $this->helperUser->email, 'first_name' => 'Original', 'last_name' => 'Helper', 'status' => 'available', 'availability' => 'available', 'competency_level' => 2]);
        $this->verifiedHelperFixture($helper);
        $this->seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $this->seekerUser->id, 'generated_alias' => 'TestSeeker']);
        $this->seekerUser->unsetRelations();
        $this->consentFixture($this->seekerUser);
        $this->session = Session::create(['helper_id' => $helper->id, 'seeker_id' => $seeker->id, 'session_status' => 'active', 'session_type' => 'chat', 'risk_level' => 'low', 'start_time' => now()->subMinutes(10), 'helper_accepted_at' => now()->subMinutes(10), 'created_date' => now()]);
        $this->session->forceFill(['helper_heartbeat_at' => now()->subSeconds(\App\Services\SessionReconnectionService::HEARTBEAT_STALE_SECONDS + 1)])->save();
    }

    private function incident(): SessionReconnection
    {
        app(SessionReconnectionService::class)->detect();

        return SessionReconnection::firstOrFail();
    }

    private function replacement(): User
    {
        $u = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $h = Helper::create(['user_account_id' => $u->id, 'email' => $u->email, 'first_name' => 'Replacement', 'last_name' => 'Helper', 'status' => 'available', 'availability' => 'available', 'competency_level' => 2]);
        $this->verifiedHelperFixture($h);
        $duty = \App\Models\HelperSchedule::create(['helper_id'=>$h->id,'date'=>now('Asia/Manila')->toDateString(),'is_active'=>true,'created_by'=>$u->id]);
        \App\Models\ReadinessCheck::create(['helper_id'=>$h->id,'helper_schedule_id'=>$duty->id,'assessment_date'=>now(),'valid_until'=>now()->addHours(2),'assessment_result'=>'ready','availability_status'=>'available','is_active'=>true]);

        return $u;
    }

    public function test_detection_is_idempotent_and_tells_the_seeker_without_notifying_moderators(): void
    {
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $this->incident();
        $count = Notification::count();
        app(SessionReconnectionService::class)->detect();
        $this->assertDatabaseCount('session_reconnections', 1);
        $this->assertSame($count, Notification::count());
        $this->assertDatabaseHas('notifications', ['user_account_id' => $this->seekerUser->id, 'title' => 'Your Helper is reconnecting']);
        $this->assertSame(0, Notification::where('user_account_id', $m->id)->count(), 'Moderators are not paged for a routine interruption.');
    }

    public function test_only_owner_can_heartbeat_and_reconnect_cancels_offer(): void
    {
        $i = $this->incident();
        $replacement = $this->replacement();
        $i->update(['status' => 'offered', 'offered_helper_id' => $replacement->helper->id, 'offered_at' => now()]);
        $this->actingAs($replacement)->postJson(route('reconnections.heartbeat', $this->session))->assertForbidden();
        $this->actingAs($this->helperUser)->postJson(route('reconnections.heartbeat', $this->session))->assertNoContent();
        $this->assertSame('reconnected', $i->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $replacement->id, 'title' => 'Replacement offer withdrawn: the original Helper reconnected']);
        $this->actingAs($replacement)->postJson(route('reconnections.accept', $i), ['accept' => true])->assertUnprocessable();
    }

    public function test_the_reconnected_notice_is_only_shown_briefly(): void
    {
        $this->incident();
        $this->actingAs($this->helperUser)->postJson(route('reconnections.heartbeat', $this->session))->assertNoContent();
        $this->getJson(route('reconnections.state', $this->session))->assertOk()->assertJson(['status' => 'reconnected', 'recovered_seconds' => 0]);
        $this->travel(2)->minutes();
        $this->assertSame(120, $this->getJson(route('reconnections.state', $this->session))->json('recovered_seconds'));
    }

    public function test_grace_period_and_duplicate_choice(): void
    {
        $i = $this->incident();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertUnprocessable();
        $this->travel(2)->minutes();
        $this->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        $count = Notification::count();
        $this->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        $this->assertSame($count, Notification::count());
        $this->assertSame('requested', $i->fresh()->status);
    }

    public function test_state_reports_whether_the_session_is_still_active(): void
    {
        $this->incident();
        $this->actingAs($this->seekerUser)->getJson(route('reconnections.state', $this->session))
            ->assertOk()->assertJson(['status' => 'interrupted', 'active' => true, 'can_choose' => false, 'transferred' => false]);

        // A session that ends while the incident is still open must expose the ended
        // state so the UI stops describing the helper as "reconnecting".
        $this->session->update(['session_status' => 'completed', 'ended_at' => now()]);
        $this->getJson(route('reconnections.state', $this->session))
            ->assertOk()->assertJson(['status' => 'interrupted', 'active' => false, 'can_choose' => false]);
    }

    public function test_a_recently_heartbeating_helper_is_not_flagged_as_interrupted(): void
    {
        // A throttled background tab may miss several 15-second ticks without
        // actually disconnecting, so silence below the stale threshold is ignored.
        $this->session->forceFill(['helper_heartbeat_at' => now()->subSeconds(90)])->save();
        app(SessionReconnectionService::class)->detect();
        $this->assertDatabaseCount('session_reconnections', 0);

        $this->session->forceFill(['helper_heartbeat_at' => now()->subSeconds(SessionReconnectionService::HEARTBEAT_STALE_SECONDS + 1)])->save();
        app(SessionReconnectionService::class)->detect();
        $this->assertDatabaseCount('session_reconnections', 1);
    }

    public function test_handoff_preserves_deadline_and_isolates_chat(): void
    {
        $i = $this->incident();
        Message::create(['session_id' => $this->session->id, 'sender_id' => $this->seekerUser->id, 'sender' => 'seeker', 'message_text' => 'Private original conversation', 'sent_datetime' => now()]);
        $u = $this->replacement();
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        // The offer goes out automatically; no Moderator step is needed.
        $this->assertSame('offered', $i->fresh()->status);
        $this->assertSame($u->helper->id, $i->fresh()->offered_helper_id);
        $deadline = app(SessionDurationService::class)->state($this->session)['remaining_seconds'];
        $this->actingAs($u)->post(route('reconnections.accept', $i), ['accept' => 1])->assertSessionHasNoErrors();
        $next = Session::findOrFail($i->fresh()->continuation_id);
        $this->assertSame($deadline, app(SessionDurationService::class)->state($next)['remaining_seconds']);
        $this->assertSame('connection_handoff', $this->session->fresh()->completion_reason);
        $this->assertSame(0, $next->messages()->count());
        $this->actingAs($this->helperUser)->getJson(route('reconnections.state', $next))->assertForbidden();
        $this->postJson(route('reconnections.heartbeat', $this->session))->assertStatus(409);
        $this->actingAs($this->seekerUser)->withSession(['session_id' => $this->session->id])->get('/session/chat')->assertOk()->assertViewHas('session', fn ($s) => $s->id === $next->id);
    }

    public function test_the_replacement_helper_gets_a_brief_and_the_seeker_keeps_their_earlier_messages(): void
    {
        $i = $this->incident();
        Message::create(['session_id' => $this->session->id, 'sender_id' => $this->seekerUser->id, 'sender' => 'seeker', 'message_text' => 'Private original conversation', 'sent_datetime' => now()]);
        $u = $this->replacement();
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();

        $this->actingAs($u)->get('/helper/reconnections')->assertOk()->assertSee('Handoff brief')->assertDontSee('Private original conversation');
        $this->post(route('reconnections.accept', $i), ['accept' => 1])->assertSessionHasNoErrors();
        $next = Session::findOrFail($i->fresh()->continuation_id);
        $this->get('/helper/chat/'.$next->id)->assertOk()->assertSee('Handoff brief')->assertDontSee('Private original conversation');
        $brief = app(\App\Services\SessionHandoffService::class)->forContinuation($next, $u->helper);
        $this->assertSame(0, $brief['history']['total'], 'The interrupted session is part of this conversation, not an earlier one.');

        $this->actingAs($this->seekerUser)->withSession(['session_id' => $next->id])->get('/session/chat')->assertOk()
            ->assertSee('Private original conversation')->assertSee("Your new Helper can't see the messages above.", false);
    }

    public function test_voice_agreements_carry_over_to_the_continued_session(): void
    {
        $this->session->update(['session_type' => 'voice', 'voice_recording_consent' => true]);
        foreach (['voice_participation', 'voice_recording'] as $purpose) {
            \App\Models\ConsentRecord::create(['seeker_id' => $this->session->seeker_id, 'session_id' => $this->session->id, 'purpose' => $purpose, 'scope' => 'Voice',
                'decision' => 'accepted', 'version' => \App\Services\ConsentService::VERSION, 'consent_given' => true, 'consent_date' => now(), 'withdrawn' => false]);
        }
        $this->assertTrue(app(\App\Services\VoiceCallService::class)->hasConsent($this->session));
        $i = $this->incident();
        $u = $this->replacement();
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        $this->actingAs($u)->post(route('reconnections.accept', $i), ['accept' => 1])->assertSessionHasNoErrors();
        $next = Session::findOrFail($i->fresh()->continuation_id);
        $this->assertSame('voice', $next->session_type);
        $this->assertTrue($next->voice_recording_consent);
        $this->assertTrue(app(\App\Services\VoiceCallService::class)->hasConsent($next));
        $this->assertFalse(app(\App\Services\VoiceRecordingService::class)->helperConsented($next), 'The new Helper agrees to the recording themselves.');
    }

    public function test_emergency_replacement_preserves_original_review_without_copying_messages(): void
    {
        $alert = app(\App\Services\EmergencyEscalationService::class)->escalateEmergency($this->session, $this->session->seeker);
        $i = $this->incident();
        $i->update(['status'=>'requested']);
        $u = $this->replacement();
        $u->helper->update(['competency_level'=>4]);
        $moderator = User::factory()->create(['role'=>'moderator','is_active'=>true]);
        $this->actingAs($moderator)->post(route('reconnections.offer', $i))->assertSessionHasNoErrors();
        $this->assertSame($u->helper->id, $i->fresh()->offered_helper_id);
        $this->actingAs($u)->post(route('reconnections.accept', $i), ['accept'=>1])->assertSessionHasNoErrors();
        $next = Session::findOrFail($i->fresh()->continuation_id);
        $this->assertSame($alert->id, $next->supportEmergencyAlert->id);
        $this->assertTrue($next->permitsEmergencySupport());
        $this->assertSame($this->session->id, $alert->fresh()->session_id);
        $this->assertNull($alert->fresh()->resolved_at);
        $this->assertSame(0, $next->messages()->count());
        $this->assertSame($alert->adviser_id, $next->review_adviser_id);
    }

    public function test_emergency_replacement_decline_does_not_repeat_or_close_review(): void
    {
        $alert = app(\App\Services\EmergencyEscalationService::class)->escalateEmergency($this->session, $this->session->seeker);
        $i = $this->incident();
        $i->update(['status'=>'requested']);
        $u = $this->replacement();
        $u->helper->update(['competency_level'=>4]);
        $m = User::factory()->create(['role'=>'moderator','is_active'=>true]);
        $this->actingAs($m)->post(route('reconnections.offer', $i))->assertSessionHasNoErrors();
        $this->actingAs($u)->post(route('reconnections.accept', $i), ['accept'=>0])->assertSessionHasNoErrors();
        $this->actingAs($m)->postJson(route('reconnections.offer', $i))->assertUnprocessable();
        $this->assertNull($i->fresh()->offered_helper_id);
        $this->assertNull($alert->fresh()->resolved_at);
        $this->assertTrue($this->session->fresh()->isActive());
    }

    public function test_emergency_cannot_be_offered_and_unrelated_roles_blocked(): void
    {
        $i = $this->incident();
        $i->update(['status' => 'requested']);
        $this->session->update(['risk_level' => 'emergency']);
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $this->actingAs($m)->postJson(route('reconnections.offer', $i))->assertUnprocessable();
        $this->actingAs($this->seekerUser)->get('/moderator/reconnections')->assertForbidden();
        $this->actingAs($this->helperUser)->get('/helper/reconnections')->assertOk();
    }

    public function test_expired_offer_returns_to_moderator_and_terminal_is_closed(): void
    {
        $i = $this->incident();
        $i->update(['status' => 'offered', 'offered_helper_id' => $this->replacement()->helper->id, 'offered_at' => now()->subMinutes(3)]);
        app(SessionReconnectionService::class)->detect();
        $this->assertSame('requested', $i->fresh()->status);
        $this->session->update(['session_status' => 'completed']);
        app(SessionReconnectionService::class)->detect();
        $this->assertSame('closed',$i->fresh()->status);
    }

    public function test_prolonged_absence_notices_are_once_per_incident_and_stop_after_reconnection(): void
    {
        $this->session->forceFill(['start_time'=>now()->subMinutes(20),'helper_heartbeat_at'=>now()->subMinutes(11)])->save();
        $incident=$this->incident();
        app(SessionReconnectionService::class)->detect();
        $this->actingAs($this->seekerUser)->getJson(route('reconnections.state',$this->session))->assertOk()->assertJsonPath('show_absence_notice',true)->assertJsonPath('absent_minutes',11);
        $this->postJson(route('session.notices.claim',$this->session),['event'=>'helper_disconnected'])->assertOk()->assertJsonPath('show',true);
        $this->postJson(route('session.notices.claim',$this->session),['event'=>'helper_disconnected'])->assertOk()->assertJsonPath('show',false);
        $this->travel(5)->minutes();
        app(SessionReconnectionService::class)->detect();
        app(SessionReconnectionService::class)->detect();
        $this->assertSame(1,\App\Models\AuditLog::where('target_type',$incident->getTable())->where('target_id',$incident->id)->where('action','connection_follow_up_15')->count());
        $this->actingAs($this->helperUser)->postJson(route('reconnections.heartbeat',$this->session))->assertSuccessful();
        $this->assertSame('reconnected',$incident->fresh()->status);
        $this->actingAs($this->seekerUser)->postJson(route('session.notices.claim',$this->session),['event'=>'helper_disconnected'])->assertOk()->assertJsonPath('show',false);
    }

    private function seekerLastSeen(int $minutes): void
    {
        $this->session->forceFill(['helper_heartbeat_at' => now(), 'seeker_heartbeat_at' => now()->subMinutes($minutes)])->save();
    }

    public function test_the_seeker_page_reports_presence_and_the_helper_sees_when_they_are_away(): void
    {
        $this->session->forceFill(['helper_heartbeat_at' => now()])->save();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.heartbeat', $this->session))->assertNoContent();
        $this->assertTrue($this->session->fresh()->seeker_heartbeat_at->gte(now()->subSecond()));
        $this->assertNull($this->getJson(route('reconnections.state', $this->session))->json('seeker'), 'The Seeker does not get the Helper-only view.');

        $this->actingAs($this->helperUser)->getJson(route('reconnections.state', $this->session))->assertJson(['seeker' => ['away' => false, 'can_end' => false]]);
        $this->seekerLastSeen(5);
        $this->getJson(route('reconnections.state', $this->session))->assertJson(['seeker' => ['away' => true, 'absent_minutes' => 5, 'can_end' => false]]);
        $this->postJson(route('reconnections.seeker-left', $this->session))->assertStatus(409);
        $this->assertTrue($this->session->fresh()->isActive());

        $this->seekerLastSeen(11);
        $this->getJson(route('reconnections.state', $this->session))->assertJson(['seeker' => ['away' => true, 'can_end' => true]]);
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.seeker-left', $this->session))->assertForbidden();
        $this->actingAs($this->helperUser)->postJson(route('reconnections.seeker-left', $this->session))
            ->assertOk()->assertJson(['redirect' => '/helper/session/'.$this->session->id.'/notes']);
        $session = $this->session->fresh();
        $this->assertSame('completed', $session->session_status);
        $this->assertSame('seeker_disconnected', $session->completion_reason);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $this->seekerUser->id, 'title' => 'Your session ended while you were away']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session_completed', 'target_id' => $session->id]);
        $this->assertSame('This session ended because the Seeker was away.', app(SessionDurationService::class)->state($session)['message']);
    }

    public function test_a_returning_seeker_keeps_the_session_open(): void
    {
        $this->seekerLastSeen(11);
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.heartbeat', $this->session))->assertNoContent();
        $this->actingAs($this->helperUser)->postJson(route('reconnections.seeker-left', $this->session))->assertStatus(409);
        $this->assertTrue($this->session->fresh()->isActive());
    }

    public function test_the_helper_is_told_at_ten_minutes_and_the_session_ends_on_its_own_at_twenty(): void
    {
        $this->seekerLastSeen(11);
        app(SessionReconnectionService::class)->detect();
        app(SessionReconnectionService::class)->detect();
        $this->assertSame(1, Notification::where('user_account_id', $this->helperUser->id)->where('title', 'The Seeker has been away for 10 minutes')->count());
        $this->assertTrue($this->session->fresh()->isActive());

        $this->seekerLastSeen(21);
        app(SessionReconnectionService::class)->detect();
        $this->assertSame('seeker_disconnected', $this->session->fresh()->completion_reason);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $this->helperUser->id, 'title' => 'Session ended: the Seeker left']);
    }

    public function test_sessions_without_seeker_presence_and_emergency_sessions_are_never_ended_for_absence(): void
    {
        $this->session->forceFill(['helper_heartbeat_at' => now(), 'start_time' => now()->subMinutes(60)])->save();
        app(SessionReconnectionService::class)->detect();
        $this->assertTrue($this->session->fresh()->isActive(), 'A session from before presence tracking is left alone.');

        $this->session->forceFill(['risk_level' => 'emergency', 'requires_immediate_action' => true])->save();
        $this->seekerLastSeen(25);
        app(SessionReconnectionService::class)->detect();
        $this->assertTrue($this->session->fresh()->isActive());
        $this->assertDatabaseHas('notifications', ['user_account_id' => $this->helperUser->id, 'title' => 'The Seeker has been away for 10 minutes']);
        $this->actingAs($this->helperUser)->getJson(route('reconnections.state', $this->session))->assertJson(['seeker' => ['away' => true, 'emergency' => true, 'can_end' => false]]);
        $this->postJson(route('reconnections.seeker-left', $this->session))->assertStatus(409);
    }

    public function test_any_page_keeps_the_helper_present_and_resolves_an_interruption(): void
    {
        $incident = $this->incident();
        $this->actingAs($this->helperUser)->postJson(route('presence'))->assertNoContent();
        $this->assertSame('reconnected', $incident->fresh()->status);
        $this->assertTrue($this->session->fresh()->helper_heartbeat_at->gte(now()->subSecond()));
        $this->actingAs($this->seekerUser)->postJson(route('presence'))->assertNoContent();
        $this->assertNotNull($this->session->fresh()->seeker_heartbeat_at);
    }

    public function test_a_seeker_who_left_does_not_trigger_helper_not_responding(): void
    {
        $this->session->forceFill(['helper_heartbeat_at' => now(), 'start_time' => now()->subMinutes(30), 'last_helper_message_at' => now()->subMinutes(9), 'seeker_heartbeat_at' => now()->subMinutes(7)])->save();
        Message::create(['session_id' => $this->session->id, 'sender_id' => $this->seekerUser->id, 'sender' => 'seeker', 'message_text' => 'brb', 'sent_datetime' => now()->subMinutes(8)]);
        $this->artisan('sessions:check-no-response')->assertSuccessful();
        $this->assertNull($this->session->fresh()->no_response_escalated_at);

        $this->session->forceFill(['seeker_heartbeat_at' => now()])->save();
        $this->artisan('sessions:check-no-response')->assertSuccessful();
        $this->assertNotNull($this->session->fresh()->no_response_escalated_at);
    }
    public function test_a_declined_or_lapsed_offer_moves_to_the_next_helper_and_moderators_hear_only_when_nobody_is_left(): void
    {
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $i = $this->incident();
        $first = $this->replacement();
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        $this->assertSame($first->helper->id, $i->fresh()->offered_helper_id);

        $second = $this->replacement();
        $this->actingAs($first)->post(route('reconnections.accept', $i), ['accept' => 0])->assertSessionHasNoErrors();
        $this->assertSame($second->helper->id, $i->fresh()->offered_helper_id, 'The next eligible Helper is offered at once.');
        // Moderators heard once that the Seeker asked; a decline that moves to the next Helper adds nothing.
        $this->assertSame(1, Notification::where('user_account_id', $m->id)->count());
        $this->assertSame(1, Notification::where('user_account_id', $m->id)->where('title', 'A Seeker asked for another Helper')->count());

        // The second lets the offer lapse; nobody else is eligible, so Moderators are told once.
        $this->travel(3)->minutes();
        app(SessionReconnectionService::class)->detect();
        app(SessionReconnectionService::class)->detect();
        $this->assertSame('requested', $i->fresh()->status);
        $this->assertSame(1, Notification::where('user_account_id', $m->id)->where('title', 'No replacement Helper available')->count());

        // A Helper who becomes available later is offered it on the next minute.
        $third = $this->replacement();
        app(SessionReconnectionService::class)->detect();
        $this->assertSame($third->helper->id, $i->fresh()->offered_helper_id);
    }

    public function test_choosing_to_wait_withdraws_an_open_offer(): void
    {
        $i = $this->incident();
        $u = $this->replacement();
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        $this->postJson(route('reconnections.choose', $this->session), ['decision' => 'wait'])->assertOk();
        $this->assertSame('waiting', $i->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $u->id, 'title' => 'Replacement offer withdrawn: the Seeker chose to wait']);
    }

    public function test_an_emergency_replacement_request_goes_to_people_not_automatic_matching(): void
    {
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $i = $this->incident();
        $this->replacement();
        $this->session->update(['risk_level' => 'emergency']);
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        app(SessionReconnectionService::class)->detect();
        $this->assertSame('requested', $i->fresh()->status);
        $this->assertNull($i->fresh()->offered_helper_id);
        $this->assertSame(1, Notification::where('user_account_id', $m->id)->where('title', 'Seeker in an emergency session asked for another Helper')->count());
    }

    private function named(User $user, string $first): User
    {
        $user->helper->update(['first_name' => $first, 'last_name' => 'Helper']);

        return $user;
    }

    public function test_moderators_are_told_when_a_seeker_asks_for_another_helper_and_can_invite_a_chosen_helper(): void
    {
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $i = $this->incident();
        $first = $this->named($this->replacement(), 'Bianca');
        $second = $this->named($this->replacement(), 'Carlo');
        $this->travel(2)->minutes();
        $this->actingAs($this->seekerUser)->postJson(route('reconnections.choose', $this->session), ['decision' => 'replace'])->assertOk();
        $offered = $i->fresh()->offered_helper_id;
        $this->assertNotNull($offered, 'Automatic matching still makes the first offer.');
        $this->assertSame(1, Notification::where('user_account_id', $m->id)->where('title', 'A Seeker asked for another Helper')->count());

        // The Moderator sees who is eligible and can invite someone else.
        $other = $offered === $first->helper->id ? $second : $first;
        $taken = $offered === $first->helper->id ? $first : $second;
        $this->actingAs($m)->get(route('moderator.reconnections'))->assertOk()
            ->assertSee('Invite a Helper')->assertSee('Bianca Helper')->assertSee('Carlo Helper')->assertDontSee('Original Helper</span>', false);
        $this->post(route('reconnections.invite', $i), ['helper_id' => $other->helper->id])
            ->assertRedirect()->assertSessionHas('success', 'Invitation sent to '.$other->helper->first_name.' Helper. They have 2 minutes to accept.');
        $this->assertSame($other->helper->id, $i->fresh()->offered_helper_id);
        $this->assertSame('offered', $i->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $other->id, 'title' => 'Replacement session offer']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $taken->id, 'title' => 'Replacement offer withdrawn: a Moderator invited another Helper']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'replacement_helper_invited', 'user_account_id' => $m->id]);

        // The original Helper, or anyone not eligible, cannot be invited.
        $this->post(route('reconnections.invite', $i), ['helper_id' => $this->helperUser->helper->id])
            ->assertSessionHasErrors(['connection' => 'That Helper cannot take this chat right now. Choose someone from the list.']);

        // The invited Helper sees the offer and accepts it.
        $this->actingAs($other)->get(route('helper.reconnections'))->assertOk()->assertSee('Accept and open chat');
        $this->post(route('reconnections.accept', $i), ['accept' => 1])->assertSessionHasNoErrors();
        $this->assertSame('transferred', $i->fresh()->status);
    }

    public function test_an_emergency_chat_can_be_offered_to_a_qualified_helper_while_its_case_is_open(): void
    {
        $alert = app(\App\Services\EmergencyEscalationService::class)->escalateEmergency($this->session, $this->session->seeker);
        $i = $this->incident();
        $i->update(['status' => 'requested']);
        $junior = $this->named($this->replacement(), 'Dana');
        $senior = $this->named($this->replacement(), 'Elias');
        $senior->helper->update(['competency_level' => 4]);
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        // Only Helpers qualified for emergency-level support are listed.
        $this->actingAs($m)->get(route('moderator.reconnections'))->assertOk()
            ->assertSee('Invite a Helper')->assertSee('Elias Helper')->assertDontSee('Dana Helper')
            ->assertSee('Emergency chats need a Helper at competency level 4 or higher.');
        $this->post(route('reconnections.invite', $i), ['helper_id' => $junior->helper->id])->assertSessionHasErrors('connection');
        $this->post(route('reconnections.invite', $i), ['helper_id' => $senior->helper->id])->assertSessionHasNoErrors();
        $this->assertSame($senior->helper->id, $i->fresh()->offered_helper_id);

        // The responsible Adviser is told who was invited.
        $this->assertDatabaseHas('notifications', ['user_account_id' => $alert->adviser->user_account_id, 'title' => 'Emergency session: a Moderator invited a replacement Helper']);
    }

    public function test_an_emergency_chat_without_an_open_case_explains_what_is_needed(): void
    {
        $i = $this->incident();
        $i->update(['status' => 'requested']);
        $this->session->update(['risk_level' => 'emergency']);
        $senior = $this->named($this->replacement(), 'Elias');
        $senior->helper->update(['competency_level' => 4]);
        $m = User::factory()->create(['role' => 'moderator', 'is_active' => true]);

        $this->actingAs($m)->get(route('moderator.reconnections'))->assertOk()->assertDontSee('Send invitation')
            ->assertSee('This chat is flagged as an emergency but has no open emergency case');
        $this->post(route('reconnections.invite', $i), ['helper_id' => $senior->helper->id])->assertSessionHasErrors('connection');
        $this->assertNull($i->fresh()->offered_helper_id);
    }

    public function test_the_seekers_find_another_helper_button_really_hides_once_a_replacement_is_underway(): void
    {
        // The dialog hides the button with the hidden attribute; the modal button style must not override it.
        $css = file_get_contents(public_path('css/compass-modals.css'));
        $this->assertMatchesRegularExpression('/\.cm-btn\[hidden\]\s*\{\s*display:\s*none\s*!important;?\s*\}/', $css);
    }
}
