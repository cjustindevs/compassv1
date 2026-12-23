<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelperAttendance;
use App\Models\HelperCompetencyHistory;
use App\Models\HelperSchedule;
use App\Models\HelpSeeker;
use App\Models\Moderator;
use App\Models\Session;
use App\Models\User;
use App\Services\HelperAttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Panel, Dec 23: Helper time in and time out, remarks, automatic time-out, Absent, and Moderator verification. */
class HelperAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Adviser $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $this->adviser = Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => $user->email]);
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 '.$time, 'Asia/Manila'));
    }

    private function helper(string $first = 'Lia', ?Adviser $adviser = null): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);

        return Helper::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Helper', 'email' => $user->email, 'adviser_id' => ($adviser ?? $this->adviser)->id])->load('user');
    }

    private function duty(Helper $helper, string $start = '18:00', string $end = '23:00'): HelperSchedule
    {
        return HelperSchedule::create(['helper_id' => $helper->id, 'date' => '2026-10-15', 'shift_start' => $start, 'shift_end' => $end, 'is_active' => true, 'created_by' => $this->adviser->user_account_id]);
    }

    private function moderator(string $first = 'Nina'): User
    {
        $user = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        Moderator::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Mod', 'email' => $user->email, 'status' => 'available']);

        return $user;
    }

    public function test_time_in_and_time_out_record_on_time_and_left_early(): void
    {
        $helper = $this->helper();
        $this->duty($helper);
        $this->at('17:00');
        $this->actingAs($helper->user)->post(route('helper.attendance.in'))
            ->assertSessionHasErrors(['attendance' => 'You have no duty to time in for now. You can time in from 30 minutes before your duty starts.']);

        $this->at('18:05');
        $this->post(route('helper.attendance.in'))->assertSessionHas('success', 'Timed in at 6:05 PM PHT.');
        $this->post(route('helper.attendance.in'))->assertSessionHasErrors(['attendance' => 'You already timed in at 6:05 PM PHT.']);
        $this->assertSame(1, HelperAttendance::count());

        $this->at('21:00');
        $this->post(route('helper.attendance.out'))->assertSessionHas('success', 'Timed out at 9:00 PM PHT (before your duty ended).');
        $record = HelperAttendance::firstOrFail();
        $this->assertSame(['On time', 'Left early'], $record->remarks());
        $this->assertSame(175, $record->workedMinutes());
        $this->post(route('helper.attendance.out'))->assertSessionHasErrors(['attendance' => 'You are not timed in. Time in first.']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_timed_in']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_timed_out']);
    }

    public function test_more_than_fifteen_minutes_after_the_start_is_late(): void
    {
        $exact = $this->helper('Exact');
        $this->duty($exact);
        $late = $this->helper('Late');
        $this->duty($late);
        $this->at('18:15');
        $this->actingAs($exact->user)->post(route('helper.attendance.in'))->assertSessionHas('success');
        $this->at('18:16');
        $this->actingAs($late->user)->post(route('helper.attendance.in'))->assertSessionHas('success', 'Timed in at 6:16 PM PHT (Late, 16 min).');
        $this->assertSame(['On time'], HelperAttendance::where('helper_id', $exact->id)->first()->remarks());
        $this->assertSame(['Late (16 min)'], HelperAttendance::where('helper_id', $late->id)->first()->remarks());
    }

    public function test_a_helper_in_a_live_session_cannot_time_out(): void
    {
        $helper = $this->helper();
        $this->duty($helper);
        $this->at('18:00');
        $this->actingAs($helper->user)->post(route('helper.attendance.in'));
        $seekerUser = User::factory()->create(['role' => 'seeker']);
        $seeker = HelpSeeker::create(['user_account_id' => $seekerUser->id, 'generated_alias' => 'CalmLake1']);
        Session::create(['seeker_id' => $seeker->id, 'helper_id' => $helper->id, 'risk_level' => 'low', 'session_type' => 'chat', 'session_status' => 'active', 'helper_accepted_at' => now(), 'start_time' => now(), 'created_date' => now()]);
        $this->post(route('helper.attendance.out'))->assertSessionHasErrors(['attendance' => 'Finish your live session before you time out.']);
        $this->assertNull(HelperAttendance::first()->time_out);
    }

    public function test_the_sweep_times_out_at_the_shift_end_and_marks_no_shows_absent_once(): void
    {
        $stayed = $this->helper('Stayed');
        $this->duty($stayed);
        $missing = $this->helper('Missing');
        $this->duty($missing);
        $tomorrow = HelperSchedule::create(['helper_id' => $missing->id, 'date' => '2026-10-16', 'shift_start' => '18:00', 'shift_end' => '23:00', 'is_active' => true, 'created_by' => $this->adviser->user_account_id]);
        $this->at('18:30');
        $this->actingAs($stayed->user)->post(route('helper.attendance.in'));

        $this->at('22:59');
        $this->assertSame(['timed_out' => 0, 'absent' => 0], app(HelperAttendanceService::class)->sweep());
        $this->at('23:05');
        $this->assertSame(['timed_out' => 1, 'absent' => 1], app(HelperAttendanceService::class)->sweep());
        $this->assertSame(['timed_out' => 0, 'absent' => 0], app(HelperAttendanceService::class)->sweep());

        $record = HelperAttendance::where('helper_id', $stayed->id)->first();
        $this->assertSame('23:00', $record->time_out->copy()->timezone('Asia/Manila')->format('H:i'));
        $this->assertSame(['Late (30 min)', 'Auto time-out'], $record->remarks());
        $this->assertSame(['Absent'], HelperAttendance::where('helper_id', $missing->id)->first()->remarks());
        $this->assertFalse(HelperAttendance::where('helper_schedule_id', $tomorrow->id)->exists());
    }

    public function test_a_moderator_verifies_a_finished_duty_once_and_explains_a_changed_time(): void
    {
        $helper = $this->helper();
        $this->duty($helper);
        $this->at('18:00');
        $this->actingAs($helper->user)->post(route('helper.attendance.in'));
        $record = HelperAttendance::firstOrFail();
        $nina = $this->moderator('Nina');
        $omar = $this->moderator('Omar');
        $this->actingAs($nina)->post(route('moderator.attendance.verify', $record->id))
            ->assertSessionHasErrors(['verify' => 'The Helper is still on this duty. Verify it after they time out.']);

        $this->at('22:00');
        $this->actingAs($helper->user)->post(route('helper.attendance.out'));
        $this->actingAs($nina)->post(route('moderator.attendance.verify', $record->id), ['verified_minutes' => 200])
            ->assertSessionHasErrors(['verification_note' => 'Say why the verified time differs from the recorded 4 h 00 min.']);
        $this->post(route('moderator.attendance.verify', $record->id), ['verified_minutes' => 200, 'verification_note' => 'Took a 40 minute break off duty.'])
            ->assertSessionHas('success', 'Verified 3 h 20 min for Lia Helper.');
        $this->actingAs($omar)->post(route('moderator.attendance.verify', $record->id))->assertSessionHasErrors(['verify' => 'Nina Mod already verified this duty.']);
        $this->assertSame(200, $record->fresh()->verified_minutes);
        $this->actingAs($this->adviser->user)->post(route('moderator.attendance.verify', $record->id))->assertForbidden();
    }

    public function test_attendance_page_export_and_adviser_scope(): void
    {
        $mine = $this->helper('Mine');
        $otherAdviserUser = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $otherAdviser = Adviser::create(['user_account_id' => $otherAdviserUser->id, 'first_name' => 'Other', 'last_name' => 'Adviser', 'email' => $otherAdviserUser->email]);
        $theirs = $this->helper('Theirs', $otherAdviser);
        foreach ([$mine, $theirs] as $helper) {
            $this->duty($helper);
        }
        $this->at('18:20');
        $this->actingAs($mine->user)->post(route('helper.attendance.in'));
        $this->at('23:30');
        app(HelperAttendanceService::class)->sweep();

        $this->actingAs($this->moderator())->get(route('moderator.attendance'))->assertOk()
            ->assertSee('Mine Helper')->assertSee('Theirs Helper')->assertSee('Late (20 min)')->assertSee('Absent')->assertSee('Verify');
        $csv = $this->get(route('moderator.attendance', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Helper,"Duty date","Duty time","Time in","Time out",Remarks', $csv);
        $this->assertStringContainsString('"Late (20 min), Auto time-out"', $csv);

        $this->actingAs($this->adviser->user)->get(route('adviser.attendance'))->assertOk()
            ->assertSee('Mine Helper')->assertDontSee('Theirs Helper')->assertDontSee('name="verified_minutes"', false);
    }

    public function test_progress_shows_verified_hours_attendance_and_competency_average_and_latest(): void
    {
        $helper = $this->helper();
        $duty = $this->duty($helper);
        HelperAttendance::create(['helper_id' => $helper->id, 'helper_schedule_id' => $duty->id, 'time_in' => Carbon::parse('2026-10-15 18:20', 'Asia/Manila'),
            'time_out' => Carbon::parse('2026-10-15 23:00', 'Asia/Manila'), 'minutes_late' => 20, 'verified_at' => now(), 'verified_minutes' => 270]);
        foreach ([[3.0, '2026-10-01'], [4.0, '2026-10-10']] as [$score, $date]) {
            HelperCompetencyHistory::forceCreate(['helper_id' => $helper->id, 'adviser_id' => $this->adviser->id, 'overall_score' => $score, 'competency_level' => 'developing', 'evaluation_date' => $date]);
        }
        $this->at('23:30');
        $this->actingAs($this->adviser->user)->get(route('adviser.helper-progress'))->assertOk()
            ->assertSee('Lia Helper')->assertSee('4.50 h')->assertSee('Average 3.50')->assertSee('(2 evaluations)', false)->assertSee('Latest 4.00');
        $this->actingAs($this->moderator())->get(route('moderator.helper-progress'))->assertOk()->assertSee('Lia Helper');
    }

    public function test_the_helper_dashboard_offers_time_in_during_a_duty(): void
    {
        $helper = $this->helper();
        $this->duty($helper);
        $this->at('17:45');
        $html = view('helper.partials.attendance-card', ['helper' => $helper])->render();
        $this->assertStringContainsString(route('helper.attendance.in'), $html);
        $this->at('18:10');
        $this->actingAs($helper->user)->post(route('helper.attendance.in'));
        $html = view('helper.partials.attendance-card', ['helper' => $helper])->render();
        $this->assertStringContainsString(route('helper.attendance.out'), $html);
        $this->assertStringContainsString('Timed in at <strong>6:10 PM PHT</strong>', $html);
    }
}
