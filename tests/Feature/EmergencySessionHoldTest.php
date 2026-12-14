<?php

namespace Tests\Feature;

use App\Events\SessionEnded;
use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\HelpSeeker;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\Session;
use App\Models\User;
use App\Services\SessionDurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** A Seeker in an emergency is not left alone: the Helper stays until an Adviser takes responsibility. */
class EmergencySessionHoldTest extends TestCase
{
    use RefreshDatabase;

    private function room(int $minutesAgo = 10): array
    {
        $this->travelTo(now()->startOfSecond());
        Event::fake([SessionEnded::class]);
        $seeker = User::factory()->create(['role' => 'seeker']);
        $profile = HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'CalmFox42']);
        $helperUser = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $helperUser->email, 'status' => 'busy']);
        $adviserUser = User::factory()->create(['role' => 'adviser']);
        $adviser = Adviser::create(['user_account_id' => $adviserUser->id, 'first_name' => 'Ada', 'last_name' => 'Cruz', 'email' => $adviserUser->email]);
        $session = Session::create(['seeker_id' => $profile->id, 'helper_id' => $helper->id, 'session_status' => 'active',
            'helper_accepted_at' => now()->subMinutes($minutesAgo), 'start_time' => now()->subMinutes($minutesAgo),
            'risk_level' => 'emergency', 'requires_immediate_action' => true]);
        $alert = EmergencyAlert::create(['session_id' => $session->id, 'seeker_id' => $profile->id, 'adviser_id' => $adviser->id,
            'trigger_reason' => 'Helper reported an emergency', 'alert_type' => 'manual', 'risk_level' => 'emergency',
            'triggered_at' => now(), 'status' => 'pending']);

        return [$seeker, $helperUser, $adviserUser, $session, $alert];
    }

    public function test_the_helper_cannot_end_the_chat_before_an_adviser_acknowledges_the_emergency(): void
    {
        [, $helper, , $session] = $this->room();

        $this->actingAs($helper)->post(route('helper.session.end', $session->id))
            ->assertRedirect(route('helper.session.chat', $session->id))
            ->assertSessionHas('error', 'Stay with the Seeker until a COMPASS Adviser acknowledges the emergency. You can end the session after that.');
        $this->assertSame('active', $session->fresh()->session_status);

        $this->actingAs($helper)->followingRedirects()->get(route('helper.session.chat', $session->id))->assertOk()
            ->assertSee('id="endSessionBtn" disabled', false)
            ->assertSee('Stay with the Seeker until a COMPASS Adviser acknowledges the emergency.');
        $this->actingAs($helper)->postJson(route('helper.session.end', $session->id))->assertStatus(409);
        $this->actingAs($helper)->getJson(route('chat.status', $session->id))
            ->assertJsonPath('session.helper_can_end', false);
        $this->assertSame('active', $session->fresh()->session_status);
    }

    public function test_after_acknowledgement_the_helper_can_end_and_the_adviser_is_told(): void
    {
        [, $helper, $adviser, $session, $alert] = $this->room();
        $alert->forceFill(['acknowledged_at' => now(), 'acknowledged_by' => $adviser->id])->save();

        $this->actingAs($helper)->getJson(route('chat.status', $session->id))->assertJsonPath('session.helper_can_end', true);
        $this->actingAs($helper)->post(route('helper.session.end', $session->id))
            ->assertRedirect(route('helper.session.notes', $session->id));

        $this->assertSame('completed', $session->fresh()->session_status);
        $this->assertTrue(Notification::where('user_account_id', $adviser->id)
            ->where('title', 'Emergency session: the Helper ended the chat')->where('link', '/adviser/emergencies/'.$alert->id)->exists());
        $this->assertSame('pending', $alert->fresh()->status, 'Ending the chat does not resolve the emergency case.');
    }

    public function test_the_time_limit_does_not_close_a_chat_while_its_emergency_case_is_open(): void
    {
        [$seeker, , , $session, $alert] = $this->room(\App\Support\ProgramRules::sessionMinutes() + 5);

        $this->assertFalse(app(SessionDurationService::class)->expire($session));
        $this->actingAs($seeker)->getJson(route('chat.status', $session->id))
            ->assertJsonPath('session.ended', false)
            ->assertJsonPath('session.requires_completion', false)
            ->assertJsonPath('session.emergency_hold', true)
            ->assertJsonPath('session.warning', false);
        $this->assertSame('active', $session->fresh()->session_status);

        $alert->forceFill(['status' => 'resolved', 'resolved_at' => now()])->save();
        $this->assertTrue(app(SessionDurationService::class)->expire($session->fresh()));
        $this->assertSame('completed', $session->fresh()->session_status);
    }

    public function test_the_seeker_can_always_leave_an_emergency_chat(): void
    {
        [$seeker, , , $session] = $this->room();

        $this->actingAs($seeker)->withSession(['session_id' => $session->id])->post(route('session.end'))
            ->assertRedirect(route('session.evaluation', ['session_id' => $session->id]));
        $this->assertSame('completed', $session->fresh()->session_status);
    }

    public function test_an_escalation_returned_as_not_an_emergency_does_not_hold_the_chat(): void
    {
        [, $helper, $adviser, $session, $alert] = $this->room();
        $alert->forceFill(['review_decision' => 'rejected', 'acknowledged_at' => now(), 'acknowledged_by' => $adviser->id])->save();

        $this->assertFalse($session->fresh()->hasOpenEmergencyCase());
        $this->actingAs($helper)->post(route('helper.session.end', $session->id))
            ->assertRedirect(route('helper.session.notes', $session->id));
        $this->assertSame('completed', $session->fresh()->session_status);
    }
}
