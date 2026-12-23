<?php

namespace Tests\Feature;

use App\Events\SessionEnded;
use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Withdrawing consent closes everything that depended on it, and only while there is something open to withdraw. */
class ConsentWithdrawalCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([SessionEnded::class]);
    }

    private function fixture(string $status = 'in_progress'): array
    {
        $au = User::factory()->create(['role' => 'adviser']);
        $a = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ada', 'last_name' => 'Cruz', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $h = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $a->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $hu->email, 'status' => 'busy']);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'QuietOwl'.$su->id, 'pseudo_id' => 'PS-WD-'.$su->id]);
        $pu = User::factory()->create(['role' => 'professional']);
        $p = PsychologyProfessional::create(['user_account_id' => $pu->id, 'first_name' => 'Assigned', 'last_name' => 'Professional', 'email' => $pu->email, 'is_available' => true]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $h->id, 'session_status' => 'completed', 'session_type' => 'chat',
            'start_time' => now()->subDay(), 'end_time' => now()->subDay()->addMinutes(40), 'helper_accepted_at' => now()->subDay(), 'created_date' => now()->subDay()]);
        $r = Referral::create(['session_id' => $session->id, 'helper_id' => $h->id, 'adviser_id' => $a->id, 'professional_id' => $p->id, 'status' => $status,
            'approved_at' => now(), 'help_seeker_consent' => true, 'consent_obtained_at' => now(), 'priority_level' => 'low',
            'referral_reason' => 'Synthetic recommendation.', 'referral_date' => now()]);

        return compact('au', 'hu', 'su', 'pu', 'p', 'r', 'session', 'seeker', 'h');
    }

    private function appointment(Referral $r, PsychologyProfessional $p, $starts): ReferralAppointment
    {
        return ReferralAppointment::create(['referral_id' => $r->id, 'professional_id' => $p->id, 'created_by' => $p->user_account_id, 'status' => 'scheduled',
            'starts_at' => $starts, 'ends_at' => $starts->copy()->addHour(), 'meeting_format' => 'video', 'meeting_details' => 'Synthetic meeting link']);
    }

    public function test_withdrawing_consent_mid_case_cancels_appointments_and_transfers_and_tells_the_professionals(): void
    {
        $f = $this->fixture();
        $upcoming = $this->appointment($f['r'], $f['p'], now()->addDays(2));
        $past = $this->appointment($f['r'], $f['p'], now()->subDays(2));
        $otherUser = User::factory()->create(['role' => 'professional']);
        $other = PsychologyProfessional::create(['user_account_id' => $otherUser->id, 'first_name' => 'Next', 'last_name' => 'Professional', 'email' => $otherUser->email, 'is_available' => true]);
        $transfer = DB::table('referral_professional_transfers')->insertGetId(['referral_id' => $f['r']->id, 'from_professional_id' => $f['p']->id,
            'to_professional_id' => $other->id, 'requested_by' => $f['au']->id, 'reason' => encrypt('Synthetic transfer reason'), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($f['su'])->post(route('seeker.privacy.decision'), ['purpose' => 'referral', 'decision' => 'withdrawn', 'referral_id' => $f['r']->id])
            ->assertRedirect(route('seeker.referrals'))->assertSessionHasNoErrors();

        $this->assertSame('withdrawn', $f['r']->fresh()->status);
        $this->assertSame('cancelled', $upcoming->fresh()->status);
        $this->assertSame('scheduled', $past->fresh()->status, 'Appointments that already ended are left as recorded.');
        $this->assertSame('cancelled', DB::table('referral_professional_transfers')->where('id', $transfer)->value('status'));
        foreach ([$f['pu'], $otherUser] as $professional) {
            $this->assertTrue(Notification::where('user_account_id', $professional->id)->where('title', 'Referral withdrawn by Seeker')->exists());
        }
        $this->assertStringContainsString('Upcoming appointments were cancelled.',
            Notification::where('user_account_id', $f['pu']->id)->where('title', 'Referral withdrawn by Seeker')->value('message'));
        $this->assertTrue(Notification::where('user_account_id', $f['au']->id)->where('title', 'Referral withdrawn by Seeker')->exists());
    }

    public function test_a_finished_referral_keeps_its_outcome(): void
    {
        $f = $this->fixture('completed');

        foreach (['withdrawn', 'declined'] as $decision) {
            $this->actingAs($f['su'])->post(route('seeker.privacy.decision'), ['purpose' => 'referral', 'decision' => $decision, 'referral_id' => $f['r']->id])
                ->assertRedirect()->assertSessionHas('error');
        }
        $this->assertSame('completed', $f['r']->fresh()->status);
        $this->assertTrue((bool) $f['r']->fresh()->help_seeker_consent);
        $this->assertDatabaseMissing('consent_records', ['referral_id' => $f['r']->id, 'decision' => 'withdrawn']);
        $this->assertFalse(Notification::where('user_account_id', $f['pu']->id)->where('title', 'Referral withdrawn by Seeker')->exists());
    }

    public function test_withdrawing_consent_during_a_live_chat_tells_the_helper(): void
    {
        // General consent can only be withdrawn when no referral is open (Dec 15), so this Seeker's referral is finished.
        $f = $this->fixture('completed');
        $live = Session::create(['seeker_id' => $f['seeker']->id, 'helper_id' => $f['h']->id, 'session_status' => 'active', 'session_type' => 'chat',
            'start_time' => now()->subMinutes(5), 'helper_accepted_at' => now()->subMinutes(6), 'created_date' => now()]);

        $this->actingAs($f['su'])->post(route('seeker.privacy.decision'), ['purpose' => 'privacy_policy', 'decision' => 'withdrawn'])
            ->assertRedirect(route('seeker.privacy'));

        $this->assertSame('cancelled', $live->fresh()->session_status);
        $this->assertTrue(Notification::where('user_account_id', $f['hu']->id)->where('title', 'The Seeker closed the session')
            ->where('link', '/helper/session/'.$live->id.'/notes')->exists());
        Event::assertDispatched(SessionEnded::class, fn ($event) => $event->session->id === $live->id && $event->endedBy === 'seeker');
    }
}
