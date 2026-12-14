<?php

namespace Tests\Feature\Admin;

use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Notification;
use App\Models\PsychologyProfessional;
use App\Models\QueueRequest;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Deactivating a Seeker never leaves a request in the queue or a referral waiting on someone who cannot sign in. */
class SeekerDeactivationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Adviser $adviser;

    private Helper $helper;

    private User $seekerUser;

    private HelpSeeker $seeker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $au = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $this->adviser = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ada', 'last_name' => 'Cruz', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $this->helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $this->adviser->id, 'first_name' => 'Peer', 'last_name' => 'Helper', 'email' => $hu->email]);
        $this->seekerUser = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $this->seeker = HelpSeeker::create(['user_account_id' => $this->seekerUser->id, 'generated_alias' => 'Quiet'.$this->seekerUser->id]);
    }

    private function deactivate()
    {
        return $this->actingAs($this->admin)->from(route('admin.users'))
            ->post(route('admin.users.deactivate', $this->seekerUser->id), ['confirm_deactivation' => '1']);
    }

    public function test_an_open_request_is_withdrawn_and_referral_staff_are_told(): void
    {
        $queue = QueueRequest::create(['seeker_id' => $this->seeker->id, 'request_date' => now(), 'queued_at' => now(), 'request_status' => 'assigned',
            'priority_level' => 'low', 'assigned_helper_id' => $this->helper->id]);
        $request = Session::create(['seeker_id' => $this->seeker->id, 'queue_request_id' => $queue->id, 'helper_id' => $this->helper->id, 'session_status' => 'helper_assigned',
            'workflow_state' => 'helper_pending_acceptance', 'risk_level' => 'low', 'session_type' => 'chat', 'submitted_at' => now(), 'created_date' => now()]);
        $earlier = Session::create(['seeker_id' => $this->seeker->id, 'helper_id' => $this->helper->id, 'session_status' => 'completed', 'risk_level' => 'moderate',
            'session_type' => 'chat', 'start_time' => now()->subWeek(), 'end_time' => now()->subWeek()->addHour(), 'created_date' => now()->subWeek()]);
        $pu = User::factory()->create(['role' => 'professional', 'is_active' => true]);
        $professional = PsychologyProfessional::create(['user_account_id' => $pu->id, 'first_name' => 'Pro', 'last_name' => 'Fessional', 'email' => $pu->email, 'is_available' => true]);
        $referral = Referral::create(['session_id' => $earlier->id, 'helper_id' => $this->helper->id, 'adviser_id' => $this->adviser->id, 'professional_id' => $professional->id,
            'status' => Referral::STATUS_IN_PROGRESS, 'approved_at' => now(), 'help_seeker_consent' => true, 'priority_level' => 'moderate',
            'referral_reason' => 'Synthetic recommendation.', 'referral_date' => now()->subWeek()]);
        $finished = Referral::create(['session_id' => $earlier->id, 'helper_id' => $this->helper->id, 'adviser_id' => $this->adviser->id, 'professional_id' => $professional->id,
            'status' => Referral::STATUS_COMPLETED, 'approved_at' => now(), 'help_seeker_consent' => true, 'priority_level' => 'low',
            'referral_reason' => 'Synthetic recommendation.', 'referral_date' => now()->subMonth()]);

        $this->deactivate()->assertRedirect(route('admin.users'))
            ->assertSessionHas('success', 'Account deactivated. 1 open request was withdrawn. The Adviser of 1 open referral was notified.');

        $this->assertFalse((bool) $this->seekerUser->fresh()->is_active);
        $this->assertSame('cancelled', $request->fresh()->session_status);
        $this->assertSame('cancelled', $queue->fresh()->request_status);
        $this->assertSame('completed', $earlier->fresh()->session_status, 'Finished sessions keep their history.');
        $this->assertDatabaseHas('notifications', ['user_account_id' => $this->helper->user_account_id, 'title' => 'Request withdrawn']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'request_cancelled', 'target_id' => $request->id]);
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status, 'The Adviser decides whether the referral continues.');
        $this->assertSame(1, Notification::where('user_account_id', $this->adviser->user_account_id)->where('title', 'Referral Seeker deactivated')->count());
        $this->assertSame(1, Notification::where('user_account_id', $pu->id)->where('title', 'Referral Seeker deactivated')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'referral_seeker_deactivated', 'target_id' => $referral->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'referral_seeker_deactivated', 'target_id' => $finished->id]);
    }

    public function test_a_seeker_in_a_live_session_or_open_emergency_is_not_cut_off(): void
    {
        $live = Session::create(['seeker_id' => $this->seeker->id, 'helper_id' => $this->helper->id, 'session_status' => 'active', 'risk_level' => 'low',
            'session_type' => 'chat', 'start_time' => now(), 'helper_accepted_at' => now(), 'created_date' => now()]);
        $this->deactivate()->assertSessionHasErrors('account');
        $this->assertTrue((bool) $this->seekerUser->fresh()->is_active);
        $this->assertSame('active', $live->fresh()->session_status);

        $live->update(['session_status' => 'completed', 'end_time' => now()]);
        $alert = EmergencyAlert::create(['session_id' => $live->id, 'seeker_id' => $this->seeker->id, 'adviser_id' => $this->adviser->id,
            'trigger_reason' => 'Synthetic emergency', 'triggered_at' => now(), 'status' => 'acknowledged', 'acknowledged_at' => now()]);
        $this->deactivate()->assertSessionHasErrors('account');
        $this->assertTrue((bool) $this->seekerUser->fresh()->is_active);

        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->deactivate()->assertSessionHas('success', 'Account deactivated.');
        $this->assertFalse((bool) $this->seekerUser->fresh()->is_active);
    }
}
