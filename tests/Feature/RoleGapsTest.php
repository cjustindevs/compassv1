<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\EmergencyAlert;
use App\Models\Helper;
use App\Models\HelperAvailabilityLog;
use App\Models\HelperSchedule;
use App\Models\HelpSeeker;
use App\Models\Referral;
use App\Models\Session;
use App\Models\User;
use App\Services\AnalyticsPeriod;
use App\Services\SessionPerformance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gaps found against the COMPASS paper: session timeout, Adviser resignation, attended duty hours, workload chart. */
class RoleGapsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The test environment turns the idle timeout off; these tests switch it back on.
        config(['compass.idle_minutes' => 60]);
    }

    private function adviser(string $name = 'Ada'): Adviser
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);

        return Adviser::create(['user_account_id' => $user->id, 'first_name' => $name, 'last_name' => 'Adviser', 'email' => $user->email]);
    }

    private function helper(Adviser $adviser, string $name = 'Hal'): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);

        return Helper::create(['user_account_id' => $user->id, 'adviser_id' => $adviser->id, 'first_name' => $name, 'last_name' => 'Helper', 'email' => $user->email]);
    }

    public function test_non_admin_roles_are_signed_out_after_an_hour_without_activity(): void
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Quiet'.$user->id]);
        $this->actingAs($user)->get(route('seeker.dashboard'))->assertOk();

        $this->travel(50)->minutes();
        $this->getJson(route('notifications.unread-count'))->assertOk();
        $this->travel(15)->minutes();
        $this->get(route('seeker.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'idle_sign_out']);
    }

    public function test_actions_keep_people_signed_in_and_live_sessions_are_never_cut(): void
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        $seeker = HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Talk'.$user->id]);
        $this->actingAs($user)->get(route('seeker.dashboard'))->assertOk();
        $this->travel(50)->minutes();
        $this->postJson(route('seeker.journal.check-in'), ['level' => 'okay'])->assertOk();
        $this->travel(50)->minutes();
        $this->get(route('seeker.dashboard'))->assertOk();

        Session::create(['seeker_id' => $seeker->id, 'session_type' => 'voice', 'session_status' => 'active', 'risk_level' => 'low', 'created_date' => now(), 'start_time' => now()]);
        $this->travel(75)->minutes();
        $this->get(route('seeker.dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_deactivating_an_adviser_hands_helpers_and_open_referrals_to_another_adviser(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $leaving = $this->adviser('Leaving');
        $taking = $this->adviser('Taking');
        $helper = $this->helper($leaving);
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'S'.$su->id]);
        $session = Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'session_type' => 'chat', 'session_status' => 'completed', 'risk_level' => 'low', 'created_date' => now()]);
        $open = Referral::create(['session_id' => $session->id, 'helper_id' => $helper->id, 'adviser_id' => $leaving->id, 'referral_reason' => 'Needs support', 'status' => 'pending_adviser']);
        $closed = Referral::create(['session_id' => $session->id, 'helper_id' => $helper->id, 'adviser_id' => $leaving->id, 'referral_reason' => 'Done', 'status' => 'closed']);

        $this->actingAs($admin)->get(route('admin.users'))->assertOk()->assertSee('Adviser who takes over their Helpers, open referrals, screening reviews and emergencies')->assertSee('data-user-role="adviser"', false);
        $this->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => '1'])->assertSessionHasErrors('replacement_adviser_id');
        $this->assertTrue($leaving->user->fresh()->is_active);
        $this->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => '1', 'replacement_adviser_id' => $leaving->id])->assertSessionHasErrors('replacement_adviser_id');

        $this->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => '1', 'replacement_adviser_id' => $taking->id])
            ->assertSessionHas('success', 'Account deactivated. 1 Helper and 1 open referral moved to Taking Adviser.');
        $this->assertFalse($leaving->user->fresh()->is_active);
        $this->assertSame($taking->id, $helper->fresh()->adviser_id);
        $this->assertSame($taking->id, $open->fresh()->adviser_id);
        $this->assertSame($leaving->id, $closed->fresh()->adviser_id, 'Finished referrals keep their history.');
        $this->assertDatabaseHas('notifications', ['user_account_id' => $taking->user_account_id, 'title' => 'Supervision handed over to you']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $helper->user_account_id, 'title' => 'New Adviser']);
    }

    public function test_deactivating_an_adviser_hands_over_their_screening_reviews_and_open_emergencies(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $leaving = $this->adviser('Leaving');
        $taking = $this->adviser('Taking');
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'S'.$su->id]);
        $review = Session::create(['seeker_id' => $seeker->id, 'session_type' => 'chat', 'session_status' => 'pending_review', 'workflow_state' => 'adviser_review_required',
            'requires_adviser_review' => true, 'review_adviser_id' => $leaving->id, 'risk_level' => 'high', 'created_date' => now()]);
        $reviewed = Session::create(['seeker_id' => $seeker->id, 'session_type' => 'chat', 'session_status' => 'completed', 'requires_adviser_review' => false,
            'review_adviser_id' => $leaving->id, 'risk_level' => 'low', 'created_date' => now()->subWeek()]);
        $open = EmergencyAlert::create(['session_id' => $review->id, 'seeker_id' => $seeker->id, 'adviser_id' => $leaving->id, 'trigger_reason' => 'Synthetic emergency',
            'triggered_at' => now(), 'status' => 'notified', 'acknowledged_at' => now()]);
        $resolved = EmergencyAlert::create(['session_id' => $reviewed->id, 'seeker_id' => $seeker->id, 'adviser_id' => $leaving->id, 'trigger_reason' => 'Synthetic emergency',
            'triggered_at' => now()->subWeek(), 'status' => 'resolved', 'resolved_at' => now()->subWeek()]);

        // No Helpers and no referrals, but work is still waiting on this Adviser, so a replacement is required.
        $this->actingAs($admin)->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => '1'])->assertSessionHasErrors('replacement_adviser_id');
        $this->assertTrue($leaving->user->fresh()->is_active);

        $this->post(route('admin.users.deactivate', $leaving->user_account_id), ['confirm_deactivation' => '1', 'replacement_adviser_id' => $taking->id])
            ->assertSessionHas('success', 'Account deactivated. 1 screening review and 1 open emergency moved to Taking Adviser.');
        $this->assertSame($taking->id, $review->fresh()->review_adviser_id);
        $this->assertSame($leaving->id, $reviewed->fresh()->review_adviser_id, 'Finished reviews keep their history.');
        $this->assertSame($taking->id, $open->fresh()->adviser_id);
        $this->assertSame($leaving->id, $resolved->fresh()->adviser_id, 'Concluded emergencies keep their history.');
        $this->assertSame(1, Session::pendingScreeningReviewForAdviser($taking->id)->count());
        $this->assertDatabaseHas('notifications', ['user_account_id' => $taking->user_account_id, 'title' => 'Screening reviews handed over to you']);
        $this->assertDatabaseHas('notifications', ['user_account_id' => $taking->user_account_id, 'notification_type' => 'emergency', 'emergency_alert_id' => $open->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'emergency_coordinator_transferred', 'target_id' => $open->id]);
    }

    public function test_an_adviser_with_nothing_to_hand_over_is_deactivated_directly(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $adviser = $this->adviser();
        $this->actingAs($admin)->post(route('admin.users.deactivate', $adviser->user_account_id), ['confirm_deactivation' => '1'])
            ->assertSessionHas('success', 'Account deactivated.');
        $this->assertFalse($adviser->user->fresh()->is_active);
    }

    public function test_only_verified_attendance_counts_as_duty_hours(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 23:30', 'Asia/Manila'));
        $adviser = $this->adviser();
        $helper = $this->helper($adviser);
        $verified = HelperSchedule::create(['helper_id' => $helper->id, 'date' => '2026-11-20', 'shift_start' => '18:00', 'shift_end' => '22:00', 'is_active' => true, 'created_by' => $adviser->user_account_id]);
        $other = HelperSchedule::create(['helper_id' => $helper->id, 'date' => '2026-11-19', 'shift_start' => '06:00', 'shift_end' => '08:00', 'is_active' => true, 'created_by' => $adviser->user_account_id]);
        \App\Models\HelperAttendance::create(['helper_id' => $helper->id, 'helper_schedule_id' => $verified->id, 'time_in' => CarbonImmutable::parse('2026-11-20 18:20', 'Asia/Manila'),
            'time_out' => CarbonImmutable::parse('2026-11-20 22:00', 'Asia/Manila'), 'minutes_late' => 20, 'verified_at' => now(), 'verified_minutes' => 210]);
        // Recorded but not verified: does not count.
        \App\Models\HelperAttendance::create(['helper_id' => $helper->id, 'helper_schedule_id' => $other->id, 'time_in' => CarbonImmutable::parse('2026-11-19 06:00', 'Asia/Manila'),
            'time_out' => CarbonImmutable::parse('2026-11-19 08:00', 'Asia/Manila')]);

        $period = new AnalyticsPeriod(CarbonImmutable::parse('2026-11-19 00:00', 'Asia/Manila'), CarbonImmutable::parse('2026-11-21 00:00', 'Asia/Manila'));
        $performance = app(SessionPerformance::class);
        $this->assertSame(6.0, $performance->scheduledHours(collect([$helper->id]), $period));
        $this->assertSame(3.5, $performance->attendedHours(collect([$helper->id]), $period));
        $this->assertSame(['late' => 1, 'absent' => 0], $performance->attendanceCounts(collect([$helper->id]), $period));
        $this->assertSame(0.0, $performance->attendedHours(collect(), $period));
    }

    public function test_adviser_dashboard_shows_helper_workload_and_attended_hours(): void
    {
        $adviser = $this->adviser();
        $busy = $this->helper($adviser, 'Busy');
        $this->helper($adviser, 'Quiet');
        $su = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $su->id, 'generated_alias' => 'S'.$su->id]);
        Session::create(['seeker_id' => $seeker->id, 'helper_id' => $busy->id, 'session_type' => 'chat', 'session_status' => 'completed', 'risk_level' => 'low',
            'created_date' => now()->subHours(2), 'start_time' => now()->subHours(2), 'end_time' => now()->subHour()]);

        $this->actingAs($adviser->user)->get(route('adviser.dashboard'))->assertOk()
            ->assertSee('Helper workload')->assertSee('Busy Helper')->assertSee('Verified duty hours')->assertSee('Late time-ins');
    }
}
