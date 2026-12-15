<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\AuditLog;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\QueueRequest;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeekerWorkflowFixtures;
use Tests\TestCase;

/** A Moderator never overrides the risk rule; they ask the responsible Adviser. */
class ModeratorAskAdviserTest extends TestCase
{
    use RefreshDatabase;
    use SeekerWorkflowFixtures;

    private function moderator(): User
    {
        $user = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        Moderator::create(['user_account_id' => $user->id, 'first_name' => 'Mara', 'last_name' => 'Moderator', 'email' => $user->email]);

        return $user->fresh();
    }

    private function adviser(string $first = 'Ada'): Adviser
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);

        return Adviser::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Cruz', 'email' => $user->email]);
    }

    /** A verified Helper supervised by the latest Adviser, so only the competency level differs between tests. */
    private function helper(int $level, bool $active = true, bool $verified = true): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => $active]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Helen', 'last_name' => 'Duty', 'email' => $user->email,
            'status' => 'available', 'availability' => 'available', 'competency_level' => $level, 'competency_risk_level' => $level,
            'max_concurrent_sessions' => 2, 'adviser_id' => Adviser::query()->latest('id')->value('id')]);
        if ($verified) {
            $this->verifiedHelperFixture($helper);
        }

        return $helper->fresh();
    }

    private function waitingRequest(array $session = []): array
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Seeker'.$user->id, 'age' => 20, 'gender' => 'prefer-not-to-say']);
        $this->consentFixture($user);
        $queue = QueueRequest::create(['seeker_id' => $seeker->id, 'request_status' => 'waiting', 'priority_level' => 'high',
            'preferred_session_type' => 'chat', 'request_date' => now()->subMinutes(7)]);
        $support = Session::create($session + ['seeker_id' => $seeker->id, 'queue_request_id' => $queue->id,
            'session_status' => Session::STATUS_WAITING, 'session_type' => 'chat', 'risk_level' => 'low',
            'submitted_at' => now(), 'created_date' => now()]);

        return [$queue, $support];
    }

    public function test_a_request_awaiting_adviser_review_explains_the_rule_and_offers_ask_adviser(): void
    {
        $adviser = $this->adviser();
        $this->helper(3);
        [$queue] = $this->waitingRequest(['risk_level' => 'high', 'requires_adviser_review' => true, 'review_adviser_id' => $adviser->id]);

        $this->actingAs($this->moderator())->get(route('moderator.queue'))->assertOk()
            ->assertSee('needs an Adviser&#039;s review before a peer Helper can be assigned', false)
            ->assertSee('Moderators cannot override this safety rule.')
            ->assertSee('action="'.route('moderator.queue.ask-adviser', $queue->id).'"', false)
            ->assertSee('Ask Adviser');
    }

    public function test_a_request_no_helper_is_trained_for_explains_the_competency_rule(): void
    {
        $this->adviser();
        $this->helper(1);
        [$queue] = $this->waitingRequest(['risk_level' => 'moderate']);

        $this->actingAs($this->moderator())->get(route('moderator.queue'))->assertOk()
            ->assertSee('No Helper is trained for this request&#039;s risk level.', false)
            ->assertSee('action="'.route('moderator.queue.ask-adviser', $queue->id).'"', false);
    }

    public function test_an_inactive_or_unverified_trained_helper_does_not_hide_the_block(): void
    {
        $this->adviser();
        $this->helper(1);
        $this->helper(3, active: false);
        $this->helper(3, verified: false);
        [$queue] = $this->waitingRequest(['risk_level' => 'moderate']);
        $moderator = $this->moderator();

        $this->actingAs($moderator)->get(route('moderator.queue'))->assertOk()
            ->assertSee('No Helper is trained for this request&#039;s risk level.', false)
            ->assertSee('action="'.route('moderator.queue.ask-adviser', $queue->id).'"', false);
        $this->post(route('moderator.queue.ask-adviser', $queue->id))->assertSessionHas('success', 'Asked Ada Cruz to review this request.');
    }

    public function test_an_ordinary_request_has_no_ask_adviser_button(): void
    {
        $this->adviser();
        $this->helper(3);
        $this->waitingRequest();

        $this->actingAs($this->moderator())->get(route('moderator.queue'))->assertOk()
            ->assertDontSee('Moderators cannot override this safety rule.')
            ->assertDontSee('ask-adviser', false);
    }

    public function test_ask_adviser_notifies_the_reviewing_adviser_once_and_records_it(): void
    {
        $reviewer = $this->adviser('Rita');
        $this->adviser('Other');
        $this->helper(3);
        [$queue, $session] = $this->waitingRequest(['risk_level' => 'high', 'requires_adviser_review' => true, 'review_adviser_id' => $reviewer->id]);
        $moderator = $this->moderator();

        $this->actingAs($moderator)->post(route('moderator.queue.ask-adviser', $queue->id))
            ->assertRedirect(route('moderator.queue'))->assertSessionHas('success', 'Asked Rita Cruz to review this request.');
        $this->actingAs($moderator)->post(route('moderator.queue.ask-adviser', $queue->id))
            ->assertSessionHas('success', 'Rita Cruz was already asked about this request.');

        $notices = Notification::where('popup_event_key', 'queue-adviser-request:'.$queue->id)->get();
        $this->assertCount(1, $notices);
        $this->assertSame($reviewer->user_account_id, $notices->first()->user_account_id);
        $this->assertSame('/adviser/screenings', $notices->first()->link);
        $this->assertSame(1, AuditLog::where('action', 'moderator_asked_adviser')->where('target_id', $session->id)->count());
        $this->assertSame('waiting', $queue->fresh()->request_status, 'Asking never assigns or overrides anything.');
    }

    public function test_ask_adviser_picks_an_active_adviser_when_none_is_reviewing(): void
    {
        $adviser = $this->adviser();
        $this->helper(1);
        [$queue] = $this->waitingRequest(['risk_level' => 'moderate']);

        $this->actingAs($this->moderator())->post(route('moderator.queue.ask-adviser', $queue->id))
            ->assertSessionHas('success', 'Asked Ada Cruz to review this request.');
        $notice = Notification::where('popup_event_key', 'queue-adviser-request:'.$queue->id)->sole();
        $this->assertSame($adviser->user_account_id, $notice->user_account_id);
        $this->assertSame('/adviser/helpers', $notice->link);
    }

    public function test_ask_adviser_is_refused_when_a_helper_can_be_assigned(): void
    {
        $this->adviser();
        $this->helper(3);
        [$queue] = $this->waitingRequest();

        $this->actingAs($this->moderator())->post(route('moderator.queue.ask-adviser', $queue->id))
            ->assertRedirect(route('moderator.queue'))
            ->assertSessionHas('error', 'This request is not blocked by the risk rule, so no Adviser review is needed.');
        $this->assertSame(0, Notification::where('popup_event_key', 'queue-adviser-request:'.$queue->id)->count());
    }

    public function test_assigning_a_blocked_request_points_to_ask_adviser(): void
    {
        $adviser = $this->adviser();
        $helper = $this->helper(3);
        [$queue] = $this->waitingRequest(['risk_level' => 'high', 'requires_adviser_review' => true, 'review_adviser_id' => $adviser->id]);

        $this->actingAs($this->moderator())->post(route('moderator.queue.assign'), ['queue_id' => $queue->id, 'helper_id' => $helper->id])
            ->assertSessionHas('error', 'This request requires a different competency or adviser review and cannot be assigned to a peer helper. Moderators cannot override this rule; use Ask Adviser in the Assign Helper window.');
        $this->assertSame('waiting', $queue->fresh()->request_status);
    }

    public function test_only_moderators_can_ask_an_adviser(): void
    {
        $adviser = $this->adviser();
        [$queue] = $this->waitingRequest(['risk_level' => 'high', 'requires_adviser_review' => true, 'review_adviser_id' => $adviser->id]);

        $this->actingAs($adviser->user)->post(route('moderator.queue.ask-adviser', $queue->id))->assertForbidden();
    }
}
