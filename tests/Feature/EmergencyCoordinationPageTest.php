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
            ->assertSeeInOrder(['Response timeline', 'Emergency raised', 'Coordinator notified', 'Acknowledged by the coordinator', 'Helper accepted', 'Referred to a Professional', 'Resolved'])
            ->assertSee('Emergency hotlines')->assertSee('tel:1553', false)->assertSee('Campus Security Office')->assertSee('tel:0744421111', false)
            ->assertSee('Message the coordinator')->assertSee('Miguel Reviewer')
            ->assertDontSee('Private fixture narrative.')
            // Another Adviser does not supervise this Helper, so there is no live link for them.
            ->assertDontSee('Watch live session');
    }

    public function test_moderator_gets_a_watch_live_link_and_can_offer_backup_to_the_coordinator(): void
    {
        [$coordinator, , $session, $alert] = $this->fixture();
        $mod = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        $this->actingAs($mod)->get(route('moderator.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()
            ->assertSee('Watch live session')->assertSee(route('moderator.live.show', $session->id), false);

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
            ->assertDontSee('Message the coordinator')->assertSee('Watch live session');

        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->actingAs($other)->get(route('adviser.emergency.coordinate', ['emergency_alerts', $alert->id]))->assertOk()
            ->assertSee('Resolved after')->assertDontSee('Message the coordinator');
        $this->post(route('adviser.emergency.message', ['emergency_alerts', $alert->id]), ['kind' => 'backup'])->assertStatus(409);
    }
}
