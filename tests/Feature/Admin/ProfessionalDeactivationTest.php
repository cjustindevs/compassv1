<?php

namespace Tests\Feature\Admin;

use App\Models\Adviser;
use App\Models\ConsentRecord;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\Referral;
use App\Models\ReferralAppointment;
use App\Models\Session;
use App\Models\User;
use App\Services\ConsentService;
use App\Services\ReferralAppointmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A Professional can be removed at once, but their open referrals are never stranded silently. */
class ProfessionalDeactivationTest extends TestCase
{
    use RefreshDatabase;

    private Adviser $adviser;

    private Helper $helper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $au = User::factory()->create(['role' => 'adviser']);
        $this->adviser = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ada', 'last_name' => 'Cruz', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper']);
        $this->helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $this->adviser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $hu->email]);
    }

    private function professional(string $name): PsychologyProfessional
    {
        $user = User::factory()->create(['role' => 'professional', 'name' => $name]);

        return PsychologyProfessional::create(['user_account_id' => $user->id, 'first_name' => $name, 'last_name' => 'Professional', 'email' => $user->email, 'is_available' => true]);
    }

    private function referral(?PsychologyProfessional $professional, string $status): Referral
    {
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'Alias'.$su->id, 'pseudo_id' => 'PS-DEACT-'.$su->id]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $this->helper->id, 'session_status' => 'completed', 'session_type' => 'chat',
            'start_time' => now()->subDay(), 'helper_accepted_at' => now()->subDay(), 'created_date' => now()->subDay()]);

        return Referral::create(['session_id' => $session->id, 'helper_id' => $this->helper->id, 'adviser_id' => $this->adviser->id, 'professional_id' => $professional?->id,
            'status' => $status, 'approved_at' => now(), 'help_seeker_consent' => true, 'consent_obtained_at' => now(), 'priority_level' => 'low',
            'referral_reason' => 'Synthetic recommendation.', 'referral_date' => now()]);
    }

    public function test_deactivating_a_professional_asks_each_adviser_to_reassign_their_open_referrals(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $leaving = $this->professional('Leaving');
        $other = $this->professional('Other');
        $active = $this->referral($leaving, Referral::STATUS_IN_PROGRESS);
        $waiting = $this->referral($leaving, Referral::STATUS_PENDING_PROFESSIONAL);
        $incoming = $this->referral($other, Referral::STATUS_ACCEPTED);
        $finished = $this->referral($leaving, Referral::STATUS_COMPLETED);
        $transfer = DB::table('referral_professional_transfers')->insertGetId(['referral_id' => $incoming->id, 'from_professional_id' => $other->id,
            'to_professional_id' => $leaving->id, 'requested_by' => $this->adviser->user_account_id, 'reason' => encrypt('Synthetic transfer reason'),
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->get(route('admin.users'))->assertOk()
            ->assertViewHas('users', fn ($users) => $users->getCollection()->firstWhere('id', (string) $leaving->user_account_id)['openCases'] === 3)
            ->assertSee('data-open-cases="3"', false)
            ->assertSee("Each one's Adviser will be notified to transfer or reassign it", false);

        $this->from(route('admin.users'))->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => 1])
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success', 'Account deactivated. 3 open referrals need another Professional; their Advisers were notified to transfer or reassign them.');

        $this->assertFalse($leaving->user->fresh()->is_active);
        $this->assertSame('cancelled', DB::table('referral_professional_transfers')->where('id', $transfer)->value('status'));
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $active->fresh()->status, 'The case itself is unchanged until the Adviser transfers it.');
        $messages = Notification::where('user_account_id', $this->adviser->user_account_id)->where('title', 'Referral needs another Professional')->pluck('message', 'link');
        $this->assertCount(3, $messages);
        $this->assertStringContainsString('Transfer it to another Professional', $messages['/adviser/referral/'.$active->id]);
        $this->assertStringContainsString('deactivated before accepting it', $messages['/adviser/referral/'.$waiting->id]);
        $this->assertStringContainsString('the transfer was cancelled', $messages['/adviser/referral/'.$incoming->id]);
        $this->assertArrayNotHasKey('/adviser/referral/'.$finished->id, $messages->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'referral_professional_deactivated', 'target_id' => $active->id]);
    }

    public function test_the_seeker_gets_no_reminder_for_an_appointment_with_a_deactivated_professional(): void
    {
        $leaving = $this->professional('Leaving');
        $referral = $this->referral($leaving, Referral::STATUS_ACCEPTED);
        $seeker = $referral->session->seeker;
        ConsentRecord::create(['seeker_id' => $seeker->id, 'document_type' => 'informed_consent', 'purpose' => 'referral', 'version' => ConsentService::VERSION,
            'decision' => 'accepted', 'consent_given' => true, 'consent_date' => now(), 'referral_id' => $referral->id, 'session_id' => $referral->session_id]);
        ReferralAppointment::create(['referral_id' => $referral->id, 'professional_id' => $leaving->id, 'created_by' => $leaving->user_account_id, 'status' => 'scheduled',
            'seeker_response' => 'confirmed', 'starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(90), 'meeting_format' => 'video', 'meeting_details' => 'Synthetic']);

        $leaving->user->update(['is_active' => false]);
        app(ReferralAppointmentService::class)->sendReminders();
        $this->assertFalse(Notification::where('user_account_id', $seeker->user_account_id)->where('title', 'Appointment reminder')->exists());

        $leaving->user->update(['is_active' => true]);
        app(ReferralAppointmentService::class)->sendReminders();
        $this->assertTrue(Notification::where('user_account_id', $seeker->user_account_id)->where('title', 'Appointment reminder')->exists());
    }

    public function test_a_professional_without_open_referrals_is_deactivated_as_before(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $leaving = $this->professional('Leaving');
        $this->referral($leaving, Referral::STATUS_COMPLETED);

        $this->actingAs($admin)->from(route('admin.users'))->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => 1])
            ->assertSessionHas('success', 'Account deactivated.');
        $this->assertDatabaseMissing('notifications', ['title' => 'Referral needs another Professional']);
    }
}
