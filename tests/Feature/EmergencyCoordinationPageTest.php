<?php

namespace Tests\Feature;

use App\Models\{Adviser, EmergencyAlert, EmergencyResource, HelpSeeker, Helper, Notification, Session, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The shared emergency coordination page shows where the case stands and lets others help the coordinator. */
class EmergencyCoordinationPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->startOfMinute());
    }

    private function adviser(string $name): User
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => $name, 'last_name' => 'Reviewer', 'email' => $user->email]);

        return $user;
    }

    /** @return array{0: User, 1: User, 2: Session, 3: EmergencyAlert} coordinator, other adviser, session, alert */
    private function fixture(): array
    {
        $coordinator = $this->adviser('Miguel');
        $other = $this->adviser('Paolo');
        $helperUser = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'adviser_id' => $coordinator->adviser->id, 'first_name' => 'Luna', 'last_name' => 'Santos', 'email' => $helperUser->email]);
        $seekerUser = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'SunnyPath64']);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'risk_level' => 'emergency', 'session_type' => 'chat',
            'session_status' => 'active', 'helper_accepted_at' => now()->subMinutes(8), 'start_time' => now()->subMinutes(10), 'created_date' => now()]);
        $alert = EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $seeker->id, 'adviser_id' => $coordinator->adviser->id,
            'status' => 'notified', 'trigger_reason' => 'Private fixture narrative.', 'triggered_at' => now()->subMinutes(12),
            'adviser_notified' => true, 'adviser_notified_at' => now()->subMinutes(11)]);
        EmergencyResource::create(['agency_name' => 'Campus Security Office', 'hotline' => '(074) 442-1111', 'description' => 'On-campus response', 'status' => 'active']);

        return [$coordinator, $other, $session, $alert];
    }

    public function test_shared_view_shows_the_timeline_hotlines_and_how_long_the_case_has_been_open(): void
    {
        [, $other, , $alert] = $this->fixture();
        $this->actingAs($other)->get(route('adviser.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()
            ->assertSee('Open for')->assertSee('12 minutes')
            ->assertSeeInOrder(['Case timeline', 'Emergency raised', 'Coordinator notified', 'Acknowledged by the coordinator', 'Helper accepted', 'Referred to a Professional', 'Emergency resolved', 'Case resolved'])
            ->assertSee('Emergency hotlines')->assertSee('tel:1553', false)->assertSee('Campus Security Office')->assertSee('tel:0744421111', false)
            ->assertSee('1 minute after')->assertSee('4 minutes after')
            ->assertSee('Message the coordinator')->assertSee('Miguel Reviewer')
            ->assertDontSee('Private fixture narrative.')
            // Another Adviser does not supervise this Helper, so there is no live link for them.
            ->assertDontSee('Watch live peer support');

        // A Helper already in the session before the emergency was raised is shown as before, not after.
        Session::whereKey($alert->session_id)->update(['helper_accepted_at' => now()->subMinutes(15)]);
        $this->get(route('adviser.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertSee('3 minutes before');
    }

    public function test_moderator_gets_a_watch_live_link_and_can_offer_backup_to_the_coordinator(): void
    {
        [$coordinator, , $session, $alert] = $this->fixture();
        $mod = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $this->actingAs($mod)->get(route('moderator.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()
            ->assertSee('Watch live peer support')->assertSee(route('moderator.live.show', $session->id), false);

        $this->post(route('moderator.emergency.message', ['emergency_alerts', $alert->id]), ['kind' => 'backup'])->assertRedirect()->assertSessionHas('success');
        $notice = Notification::where('user_account_id', $coordinator->id)->where('title', 'like', 'Emergency #'.$alert->id.':%')->sole();
        $this->assertStringContainsString('can back you up', $notice->title);
        $this->assertStringContainsString('(Moderator) is available to help', $notice->message);
        $this->assertDatabaseHas('audit_logs', ['action' => 'emergency_coordination_message_sent']);

        // A written message needs text and is kept short.
        $this->post(route('moderator.emergency.message', ['emergency_alerts', $alert->id]), ['kind' => 'note'])->assertSessionHasErrors(['note' => 'Write your message.']);
        $this->post(route('moderator.emergency.message', ['emergency_alerts', $alert->id]), ['kind' => 'note', 'note' => str_repeat('a', 301)])->assertSessionHasErrors('note');
        $this->post(route('moderator.emergency.message', ['emergency_alerts', $alert->id]), ['kind' => 'note', 'note' => 'The Helper asked for guidance.'])->assertSessionHasNoErrors();
        $this->assertTrue(Notification::where('user_account_id', $coordinator->id)->where('message', 'like', '%(Moderator): The Helper asked for guidance.')->exists());
    }

    public function test_the_coordinator_is_not_offered_a_message_to_themselves_and_closed_cases_take_no_messages(): void
    {
        [$coordinator, $other, , $alert] = $this->fixture();
        $this->actingAs($coordinator)->get(route('adviser.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()
            ->assertDontSee('Message the coordinator')->assertSee('Watch live peer support');

        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->actingAs($other)->get(route('adviser.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()
            ->assertSee('Resolved after')->assertDontSee('Message the coordinator');
        $this->post(route('adviser.emergency.message', ['emergency_alerts', $alert->id]), ['kind' => 'backup'])->assertRedirect()->assertSessionHas('error');
    }

    public function test_anyone_on_the_case_records_an_action_that_everyone_sees_and_the_coordinator_is_told(): void
    {
        [$coordinator, $other, , $alert] = $this->fixture();
        $url = route('adviser.emergency.coordinate', ['emergency_alerts', $alert->id]);
        $this->actingAs($other)->get($url)->assertOk()->assertSee('Record an action')->assertSee('Not yet')->assertDontSee('@else', false)->assertSee('Call NCMH 1553')->assertSee('No actions recorded yet.');

        $this->post(route('adviser.emergency.record', ['emergency_alerts', $alert->id]), ['action' => 'other'])->assertSessionHasErrors(['note' => 'Describe what you did.']);
        $this->post(route('adviser.emergency.record', ['emergency_alerts', $alert->id]), ['action' => 'called_911'])->assertSessionHas('success', 'Recorded: Called emergency services (911).');
        $this->assertTrue(Notification::where('user_account_id', $coordinator->id)->where('title', 'Emergency #'.$alert->id.': Paolo Reviewer recorded an action')->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'emergency_coordination_action_recorded']);

        // The coordinator sees who did what.
        $this->actingAs($coordinator)->get($url)->assertOk()->assertSeeInOrder(['Actions taken', 'Called emergency services (911)', 'Paolo Reviewer (Adviser)']);

        // A concluded case takes no more actions and shows no action bar.
        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->post(route('adviser.emergency.record', ['emergency_alerts', $alert->id]), ['action' => 'called_ncmh'])->assertRedirect()->assertSessionHas('error');
        $this->get($url)->assertOk()->assertDontSee('aria-label="Emergency actions"', false)->assertSee('Called emergency services (911)');
    }

    public function test_guide_the_helper_reaches_only_the_helper_and_is_logged(): void
    {
        [, , $session, $alert] = $this->fixture();
        $mod = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $this->actingAs($mod)->get(route('moderator.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()->assertSee('Guide the Helper')->assertSee('Send to Helper');

        $this->post(route('moderator.emergency.guide', ['emergency_alerts', $alert->id]), ['guidance' => 'note'])->assertSessionHasErrors(['note' => 'Write your guidance.']);
        $this->post(route('moderator.emergency.guide', ['emergency_alerts', $alert->id]), ['guidance' => 'safety'])->assertSessionHas('success', 'Guidance sent to Luna Santos.');
        $helperUser = $session->helper->user_account_id;
        $this->assertTrue(Notification::where('user_account_id', $helperUser)->where('title', 'Emergency guidance for your session')
            ->where('message', 'A Moderator coordinating this emergency: Ask the Seeker if they are safe right now and where they are.')->exists());
        $this->assertFalse(Notification::where('user_account_id', $session->seeker->user_account_id)->exists());
        $this->get(route('moderator.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertSee('Sent guidance to the Helper');

        // No Helper on a finished session: nothing to guide.
        $session->update(['session_status' => 'completed']);
        $this->post(route('moderator.emergency.guide', ['emergency_alerts', $alert->id]), ['guidance' => 'stay'])->assertRedirect()->assertSessionHas('error');
    }

    public function test_the_coordinator_works_the_emergency_in_four_steps_on_one_page(): void
    {
        [$coordinator, , , $alert] = $this->fixture();
        $this->actingAs($coordinator);

        $html = $this->get(route('adviser.emergencies.show', $alert))->assertOk()
            ->assertSeeInOrder(['aria-label="Emergency steps"', 'Acknowledge', 'Keep safe', 'Get help', 'Resolve'], false)
            ->assertSeeInOrder(['id="step-acknowledge"', 'id="step-safe"', 'id="step-help"', 'id="step-resolve"'], false)
            // The coordination tools are on this page, so the coordinator does not switch pages.
            ->assertSee('Record an action')->assertSee('Guide the Helper')->assertSee('Watch live peer support')
            ->assertSee('Case timeline')->assertSee('Campus Security Office')->assertSee('Peer support')
            ->assertSee('Acknowledge and coordinate')
            ->getContent();
        $this->assertMatchesRegularExpression('/<li class="[^"]*is-current[^"]*">\s*<a href="#step-acknowledge" aria-current="step"/', $html);

        // One click acknowledges; no note to write.
        $this->post(route('adviser.emergencies.action', $alert), ['action' => 'acknowledged', 'notes' => 'Acknowledged. I am coordinating this emergency.'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($alert->fresh()->acknowledged_at);

        // The Helper has already accepted, so Keep safe is done and Get help is next.
        $html = $this->get(route('adviser.emergencies.show', $alert))->assertOk()
            ->assertDontSee('Acknowledge and coordinate')->assertSee('Acknowledged')->getContent();
        $this->assertMatchesRegularExpression('/<li class="[^"]*is-current[^"]*">\s*<a href="#step-help" aria-current="step"/', $html);
        $this->assertSame(1, substr_count($html, '<h1'));

        // Once resolved, nothing is offered except the outcome.
        $this->post(route('adviser.emergencies.resolve', $alert), ['resolution_outcome' => 'seeker_safe', 'resolution_notes' => 'Seeker safe with family; follow-up booked.'])->assertSessionHasNoErrors();
        $this->get(route('adviser.emergencies.show', $alert))->assertOk()->assertSee('Seeker safe with family; follow-up booked.')
            ->assertDontSee('data-dialog-open="ecRecord"', false)->assertDontSee('aria-current="step"', false)->assertDontSee('name="resolution_notes"', false);
    }
}
