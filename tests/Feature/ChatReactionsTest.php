<?php

namespace Tests\Feature;

use App\Events\MessageReactionsUpdated;
use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\Session;
use App\Models\User;
use App\Support\ChatReactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** P-DAF chat reactions: one face per person per message, only for the two people in a live session. */
class ChatReactionsTest extends TestCase
{
    use RefreshDatabase;

    private User $seekerUser;

    private User $helperUser;

    private Session $session;

    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();
        $au = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $au->email]);
        $this->helperUser = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $this->helperUser->id, 'adviser_id' => $adviser->id, 'first_name' => 'Rina', 'last_name' => 'Helper', 'email' => $this->helperUser->email]);
        $this->seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $this->seekerUser->id, 'generated_alias' => 'QuietRiver11', 'pseudo_id' => 'PS-'.$this->seekerUser->id]);
        $this->session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'review_adviser_id' => $adviser->id,
            'session_status' => 'active', 'session_type' => 'chat', 'start_time' => now()->subMinutes(5), 'helper_accepted_at' => now()->subMinutes(5), 'created_date' => now()->subMinutes(6)]);
        $this->message = Message::create(['session_id' => $this->session->id, 'sender_id' => $this->helperUser->id, 'sender' => 'helper',
            'message_text' => 'How are you feeling right now?', 'sent_datetime' => now(), 'is_reviewed' => false]);
    }

    private function react(User $user, ?string $reaction, ?Message $message = null)
    {
        return $this->actingAs($user)->postJson(route('chat.react'), ['message_id' => ($message ?? $this->message)->id, 'reaction' => $reaction]);
    }

    public function test_a_participant_reacts_changes_and_removes_with_one_reaction_per_message(): void
    {
        Event::fake([MessageReactionsUpdated::class]);

        $this->react($this->seekerUser, 'hug')->assertOk()
            ->assertJson(['message_id' => $this->message->id, 'reactions' => [['user_id' => $this->seekerUser->id, 'reaction' => 'hug']]]);
        $this->react($this->seekerUser, 'thanks')->assertOk()->assertJsonCount(1, 'reactions')->assertJsonPath('reactions.0.reaction', 'thanks');
        $this->react($this->helperUser, 'love')->assertOk()->assertJsonCount(2, 'reactions');
        $this->assertSame(1, MessageReaction::where('user_account_id', $this->seekerUser->id)->count());

        // The same face again takes it away.
        $this->react($this->seekerUser, 'thanks')->assertOk()->assertJsonCount(1, 'reactions');
        $this->assertDatabaseMissing('message_reactions', ['user_account_id' => $this->seekerUser->id]);

        Event::assertDispatched(MessageReactionsUpdated::class, fn ($e) => $e->sessionId === $this->session->id && $e->messageId === $this->message->id);
    }

    public function test_message_list_carries_reactions_for_both_people(): void
    {
        $this->react($this->seekerUser, 'with')->assertOk();
        $this->actingAs($this->helperUser)->getJson(route('chat.messages', $this->session->id))->assertOk()
            ->assertJsonPath('messages.0.reactions.0.reaction', 'with')
            ->assertJsonPath('messages.0.reactions.0.user_id', $this->seekerUser->id);
    }

    public function test_only_known_faces_are_accepted(): void
    {
        $this->react($this->seekerUser, 'angry')->assertStatus(422);
        $this->react($this->seekerUser, '<script>')->assertStatus(422);
        $this->assertDatabaseCount('message_reactions', 0);
    }

    public function test_people_outside_the_session_cannot_react(): void
    {
        $stranger = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create(['user_account_id' => $stranger->id, 'generated_alias' => 'OtherFox1', 'pseudo_id' => 'PS-'.$stranger->id]);
        $this->react($stranger, 'hug')->assertForbidden();
        $this->react(User::factory()->create(['role' => 'adviser', 'is_active' => true]), 'hug')->assertForbidden();
        $this->assertDatabaseCount('message_reactions', 0);
    }

    public function test_reacting_stops_when_the_session_has_ended_and_reactions_go_with_their_message(): void
    {
        $this->react($this->seekerUser, 'hug')->assertOk();
        $this->session->update(['session_status' => 'completed']);
        $this->react($this->seekerUser, 'love')->assertStatus(409);
        $this->assertDatabaseHas('message_reactions', ['reaction' => 'hug']);

        $this->message->delete();
        $this->assertDatabaseCount('message_reactions', 0);
    }

    public function test_every_face_is_drawn_in_the_sprite_and_listed_for_the_picker(): void
    {
        $sprite = file_get_contents(resource_path('views/partials/chat-reactions-sprite.blade.php'));
        $list = file_get_contents(resource_path('js/chat-reaction-list.js'));
        $this->assertCount(24, ChatReactions::IDS);
        foreach (ChatReactions::IDS as $id) {
            $this->assertStringContainsString('id="crx-rx-'.$id.'"', $sprite, $id);
            $this->assertStringContainsString('"id": "'.$id.'"', $list, $id);
        }
    }

    public function test_both_chat_rooms_draw_the_faces(): void
    {
        foreach (['session/chat', 'session/voice', 'helper/chat/show'] as $view) {
            $this->assertStringContainsString("@include('partials.chat-reactions-sprite')", file_get_contents(resource_path("views/{$view}.blade.php")), $view);
        }
        $this->assertStringContainsString("import { ChatReactions } from './chat-reactions';", file_get_contents(resource_path('js/chat.js')));
    }
}
