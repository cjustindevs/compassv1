<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA Dec 12: Seeker Referrals and Appointments page (Back to Chat, less text, tidy layout). */
class SeekerReferralsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $seekerUser;

    private HelpSeeker $seeker;

    private Helper $helper;

    private Adviser $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        $au = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $this->adviser = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $this->helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $this->adviser->id, 'first_name' => 'Rina', 'last_name' => 'Helper', 'email' => $hu->email]);
        $this->seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $this->seeker = HelpSeeker::create(['user_account_id' => $this->seekerUser->id, 'generated_alias' => 'QuietRiver11', 'pseudo_id' => 'PS-'.$this->seekerUser->id]);
    }

    private function chatSession(string $status, bool $accepted = true): Session
    {
        return Session::create(['seeker_id' => $this->seeker->id, 'helper_id' => $this->helper->id, 'review_adviser_id' => $this->adviser->id,
            'session_status' => $status, 'session_type' => 'chat', 'start_time' => now()->subHour(),
            'helper_accepted_at' => $accepted ? now()->subHour() : null, 'created_date' => now()->subHour()]);
    }

    private function referral(Session $session, string $status, array $extra = []): Referral
    {
        return Referral::create(array_merge(['session_id' => $session->id, 'helper_id' => $this->helper->id, 'adviser_id' => $this->adviser->id,
            'status' => $status, 'approved_at' => now(), 'priority_level' => 'low', 'referral_reason' => 'Short reason.', 'referral_date' => now()], $extra));
    }

    private function page(): string
    {
        return $this->actingAs($this->seekerUser)->get(route('seeker.referrals'))->assertOk()->getContent();
    }

    public function test_back_to_chat_appears_only_during_a_live_chat_and_opens_that_chat(): void
    {
        $done = $this->chatSession('completed');
        $this->referral($done, Referral::STATUS_PENDING_CONSENT);
        $this->assertStringNotContainsString('data-back-to-chat', $this->page());

        $live = $this->chatSession('active');
        $html = $this->page();
        $this->assertStringContainsString('data-back-to-chat', $html);
        $this->assertStringContainsString('Back to Chat', $html);
        $this->assertStringContainsString(e(route('session.chat', ['session_id' => $live->id])), $html);
    }

    public function test_a_chat_still_waiting_for_its_helper_gets_no_back_to_chat_button(): void
    {
        $this->referral($this->chatSession('completed'), Referral::STATUS_PENDING_CONSENT);
        $this->chatSession('active', accepted: false);
        $this->assertStringNotContainsString('data-back-to-chat', $this->page());
    }

    public function test_open_referrals_come_first_and_past_ones_are_folded(): void
    {
        $done = $this->chatSession('completed');
        $open = $this->referral($done, Referral::STATUS_PENDING_CONSENT);
        $past = $this->referral($done, 'declined', ['consent_declined_at' => now()]);

        $html = $this->page();
        $this->assertStringContainsString('Needs your attention', $html);
        $this->assertStringContainsString('Past referrals', $html);
        $this->assertLessThan(strpos($html, 'Past referrals'), strpos($html, 'id="referral-title-'.$open->id.'"'));
        $this->assertMatchesRegularExpression('#<details class="referral-past-item">\s*<summary><strong>Referral \#'.$past->id.'</strong>#', $html);
        $this->assertStringContainsString('You declined this referral. Your decision was recorded.', $html);
    }

    public function test_a_long_reason_is_shortened_with_a_way_to_read_all_of_it(): void
    {
        $long = str_repeat('Ongoing stress from school deadlines and family expectations. ', 6);
        $this->referral($this->chatSession('completed'), Referral::STATUS_PENDING_CONSENT, ['referral_reason' => trim($long)]);

        $html = $this->page();
        $this->assertStringContainsString('Read the full reason', $html);
        $this->assertStringContainsString(e(\Illuminate\Support\Str::limit(trim($long), 180)), $html);
        $this->assertStringContainsString(e(trim($long)), $html, 'The full reason stays available.');
    }
}
