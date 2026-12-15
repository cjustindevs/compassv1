<?php

namespace Tests\Feature;

use App\Models\HelpSeeker;
use App\Models\Helper;
use App\Models\Session;
use App\Models\User;
use App\Services\ConsentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "… is typing" reaches the other person through polling when live updates are off. */
class ChatTypingTest extends TestCase
{
    use RefreshDatabase;

    private function room(): array
    {
        $this->travelTo(now()->startOfSecond());
        $seeker = User::factory()->create(['role' => 'seeker']);
        $profile = HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'CalmFox42']);
        $this->actingAs($seeker);
        foreach (['privacy_policy', 'informed_consent'] as $purpose) app(ConsentService::class)->decide($seeker, $purpose, 'accepted');
        $helperUser = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $helperUser->email, 'status' => 'busy']);
        $session = Session::create(['seeker_id' => $profile->id, 'helper_id' => $helper->id, 'session_type' => 'chat', 'session_status' => 'active',
            'workflow_state' => 'session_active', 'helper_accepted_at' => now()->subMinutes(5), 'start_time' => now()->subMinutes(5)]);

        return [$seeker, $helperUser, $session];
    }

    public function test_the_other_person_sees_typing_until_it_stops_or_expires(): void
    {
        [$seeker, $helper, $session] = $this->room();

        $this->actingAs($seeker)->postJson(route('chat.typing'), ['session_id' => $session->id, 'typing' => true])->assertOk();
        $this->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', false);
        $this->actingAs($helper)->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', true);
        $this->getJson(route('chat.messages', $session->id))->assertJsonPath('peer_typing', true);

        $this->actingAs($seeker)->postJson(route('chat.typing'), ['session_id' => $session->id, 'typing' => false])->assertOk();
        $this->actingAs($helper)->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', false);

        $this->actingAs($seeker)->postJson(route('chat.typing'), ['session_id' => $session->id, 'typing' => true])->assertOk();
        $this->travel(7)->seconds();
        $this->actingAs($helper)->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', false);
    }

    public function test_sending_a_message_clears_the_typing_signal(): void
    {
        [$seeker, $helper, $session] = $this->room();

        $this->actingAs($helper)->postJson(route('chat.typing'), ['session_id' => $session->id, 'typing' => true])->assertOk();
        $this->actingAs($seeker)->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', true);
        $this->actingAs($helper)->postJson(route('helper.session.chat.send', $session->id), ['message' => 'Hello'])->assertSuccessful();
        $this->actingAs($seeker)->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', false);
    }

    public function test_only_participants_of_a_live_session_can_signal_typing(): void
    {
        [$seeker, $helper, $session] = $this->room();

        $this->actingAs(User::factory()->create(['role' => 'seeker']))
            ->postJson(route('chat.typing'), ['session_id' => $session->id, 'typing' => true])->assertForbidden();

        $session->update(['session_status' => 'completed', 'end_time' => now()]);
        $this->actingAs($seeker)->postJson(route('chat.typing'), ['session_id' => $session->id, 'typing' => true])->assertOk();
        $this->actingAs($helper)->getJson(route('chat.status', $session->id))->assertJsonPath('peer_typing', false);
    }
}
