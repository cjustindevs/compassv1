<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\ProfessionalNote;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA round 2, Seeker module: withdraw notifications, wait note, one history per Seeker. */
class SeekerReferralQaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function fixture(string $status = 'in_progress'): array
    {
        $au = User::factory()->create(['role' => 'adviser']);
        $a = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Qa', 'last_name' => 'Adviser', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $h = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $a->id, 'first_name' => 'Qa', 'last_name' => 'Helper', 'email' => $hu->email]);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'QaAlias'.$su->id, 'pseudo_id' => 'PS-QA-'.$su->id]);
        $pu = User::factory()->create(['role' => 'professional']);
        $p = PsychologyProfessional::create(['user_account_id' => $pu->id, 'first_name' => 'Qa', 'last_name' => 'Professional', 'email' => $pu->email, 'is_available' => true]);
        $make = function (string $status, $date) use ($seeker, $h, $a, $p) {
            $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $h->id, 'review_adviser_id' => $a->id, 'session_status' => 'completed', 'session_type' => 'chat', 'start_time' => $date, 'helper_accepted_at' => $date, 'created_date' => $date]);

            return Referral::create(['session_id' => $session->id, 'helper_id' => $h->id, 'adviser_id' => $a->id, 'professional_id' => $p->id, 'status' => $status,
                'approved_at' => $date, 'help_seeker_consent' => true, 'consent_obtained_at' => $date, 'accepted_at' => $date, 'priority_level' => 'low',
                'referral_reason' => 'Synthetic recommendation.', 'referral_date' => $date]);
        };

        return [$su, $pu, $make($status, now()->subDays(10)), $make, $p];
    }

    /** Pretend the Seeker's contact details are in the Identity Vault (the vault itself is a separate database). */
    private function contactDetailsShared(bool $shared = true): void
    {
        $this->partialMock(\App\Services\IdentityVaultService::class, fn ($mock) => $mock->shouldReceive('hasCurrentSubmission')->andReturn($shared));
    }

    public function test_seeker_and_professional_are_notified_when_the_seeker_withdraws_a_referral(): void
    {
        [$su, $pu, $referral] = $this->fixture();
        $this->actingAs($su)->post(route('seeker.privacy.decision'), ['purpose' => 'referral', 'decision' => 'withdrawn', 'referral_id' => $referral->id])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('notifications', ['user_account_id' => $su->id, 'title' => 'Referral withdrawn']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $pu->id, 'title' => 'Referral withdrawn by Seeker']);
    }

    public function test_seeker_is_notified_when_staff_close_a_referral(): void
    {
        [$su, $pu, $referral] = $this->fixture();
        $referral->update(['status' => Referral::STATUS_CLOSED, 'closed_date' => now()]);

        $this->assertDatabaseHas('notifications', ['user_account_id' => $su->id, 'title' => 'Referral closed']);
        $this->assertDatabaseMissing('notifications', ['user_account_id' => $pu->id, 'title' => 'Referral withdrawn by Seeker']);
        $this->assertSame(1, Notification::where('user_account_id', $su->id)->count());
    }

    public function test_seeker_sees_a_wait_note_and_emergency_numbers_while_the_professional_reviews(): void
    {
        $this->contactDetailsShared();
        [$su, , $referral] = $this->fixture(Referral::STATUS_PENDING_PROFESSIONAL);

        $this->actingAs($su)->get(route('seeker.referrals'))->assertOk()
            ->assertSee('Please wait for the Professional')
            ->assertSee('href="tel:911"', false)->assertSee('href="tel:1553"', false);
    }

    public function test_seeker_sees_one_status_without_a_repeated_pending_line_or_their_adviser(): void
    {
        $this->contactDetailsShared();
        [$su, , $referral] = $this->fixture(Referral::STATUS_PENDING_PROFESSIONAL);
        $html = $this->actingAs($su)->get(route('seeker.referrals'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="referral-status is-wait"'));
        $this->assertStringNotContainsString('Professional assignment pending', $html);
        // A Seeker has no Adviser of their own.
        $this->assertDoesNotMatchRegularExpression('/\byour Adviser/i', strip_tags($html));
        $this->assertStringContainsString('Their name appears here after you share your contact details below.', $html);

        // Before a Professional is assigned, the Seeker is told a COMPASS Adviser is choosing one.
        $referral->update(['professional_id' => null, 'status' => Referral::STATUS_PENDING_ADVISER_ASSIGNMENT]);
        $this->get(route('seeker.referrals'))->assertOk()->assertSee('Choosing a Professional for you')->assertSee('A COMPASS Adviser is choosing a Professional');

        // Once accepted, the status turns into a confirmation.
        $referral->update(['professional_id' => \App\Models\PsychologyProfessional::value('id'), 'status' => Referral::STATUS_ACCEPTED]);
        $this->get(route('seeker.referrals'))->assertOk()->assertSee('class="referral-status is-done"', false)->assertSee('Your Professional accepted');
    }

    public function test_professional_sees_one_history_across_follow_up_referrals_for_the_same_seeker(): void
    {
        [, $pu, $first, $make] = $this->fixture();
        $followUp = $make('in_progress', now()->subDay());
        ProfessionalNote::create(['referral_id' => $first->id, 'session_id' => $first->session_id, 'professional_id' => $first->professional_id, 'intervention_type' => 'assessment', 'notes' => 'First intake note.']);

        $this->actingAs($pu)->get(route('professional.cases.show', $followUp->case_reference))->assertOk()
            ->assertSee('Case history with this Seeker')
            ->assertSee('Referral #'.$first->id)->assertSee('Follow-up 1')
            ->assertSee('First intake note.');
    }

    public function test_after_agreeing_the_seeker_is_asked_for_contact_details_before_a_professional_is_chosen(): void
    {
        [$su, , $referral] = $this->fixture(Referral::STATUS_PENDING_PROFESSIONAL);
        // Right after the Seeker agrees: no Professional yet and no contact details.
        $referral->update(['professional_id' => null, 'accepted_at' => null]);
        $this->contactDetailsShared(false);

        $html = $this->actingAs($su)->get(route('seeker.referrals'))->assertOk()
            ->assertSee('class="referral-status is-action"', false)
            ->assertSee('Share your contact details to continue')
            ->assertSee('A COMPASS Adviser can only arrange your Professional after you share how they can reach you.')
            ->assertSee('Your action needed')
            ->assertSee('Needed to continue')
            ->assertDontSee('Please wait for the Professional')
            ->assertDontSee('(optional)</span></h3>', false)
            ->getContent();
        $this->assertStringNotContainsString('You do not need to do anything else right now.', $html);

        // Details saved: a COMPASS Adviser chooses the Professional.
        $this->contactDetailsShared(true);
        $this->get(route('seeker.referrals'))->assertOk()
            ->assertSee('Choosing a Professional for you')
            ->assertSee('Your contact details are saved')
            ->assertDontSee('Needed to continue');

        // A Professional is assigned: now the Seeker waits for them.
        $referral->update(['professional_id' => PsychologyProfessional::value('id')]);
        $this->get(route('seeker.referrals'))->assertOk()->assertSee('Please wait for the Professional');
    }

    public function test_the_adviser_can_remind_the_seeker_to_share_contact_details(): void
    {
        [$su, , $referral] = $this->fixture(Referral::STATUS_PENDING_PROFESSIONAL);
        $referral->update(['professional_id' => null, 'accepted_at' => null]);
        $this->contactDetailsShared(false);
        $adviser = $referral->adviser->user;

        $this->actingAs($adviser)->get(route('adviser.referral.show', $referral->case_reference))->assertOk()
            ->assertSee('Waiting for Seeker contact details')->assertSee('Remind the Seeker');
        $this->post(route('adviser.referral.remind-contact', $referral->case_reference))
            ->assertRedirect()->assertSessionHas('success', 'Reminder sent. The Seeker will see it in their notifications.');
        $this->assertDatabaseHas('notifications', ['user_account_id' => $su->id, 'title' => 'Share your contact details to continue your referral', 'link' => '/seeker/referrals']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'referral_contact_reminder_sent']);

        // One reminder an hour.
        $this->post(route('adviser.referral.remind-contact', $referral->case_reference))
            ->assertRedirect()->assertSessionHas('error', 'A reminder was already sent in the last hour.');
        $this->assertSame(1, Notification::where('user_account_id', $su->id)->where('title', 'Share your contact details to continue your referral')->count());

        // Not needed once the details are in.
        $this->contactDetailsShared(true);
        $this->travel(2)->hours();
        $this->post(route('adviser.referral.remind-contact', $referral->case_reference))
            ->assertRedirect()->assertSessionHas('error', 'The Seeker has already shared their contact details.');
    }
}
