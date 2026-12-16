<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelperSchedule;
use App\Models\Moderator;
use App\Models\ReadinessCheck;
use App\Models\User;
use App\Services\HelperEligibilityService;
use App\Services\OperatingHoursService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Client decision: duty hours are customizable per duty (same day), the forms start at 6:00 PM to
 * 11:00 PM, live support follows the open shifts, and no new session starts in a shift's last 30 minutes.
 */
class CustomDutyHoursTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-02 09:00', 'Asia/Manila')->utc());
        config(['app.enforce_duty_hours' => true, 'app.relax_duty_hours' => false]);
    }

    private function helper(): Helper
    {
        $user = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Duty', 'last_name' => 'Helper', 'email' => $user->email,
            'status' => 'available', 'availability' => 'available', 'competency_level' => 4]);
        $this->verifiedHelperFixture($helper);

        return $helper->fresh();
    }

    private function moderator(): User
    {
        $user = User::factory()->create(['role' => 'moderator']);
        Moderator::create(['user_account_id' => $user->id, 'first_name' => 'Mod', 'last_name' => 'Erator', 'email' => $user->email]);

        return $user;
    }

    private function shift(Helper $helper, string $date, string $start, string $end): HelperSchedule
    {
        return HelperSchedule::create(['helper_id' => $helper->id, 'date' => $date, 'shift_start' => $start, 'shift_end' => $end, 'is_active' => true, 'created_by' => $helper->user_account_id]);
    }

    private function at(string $time): Carbon
    {
        return Carbon::parse($time, 'Asia/Manila');
    }

    public function test_both_schedule_forms_start_at_six_to_eleven_pm(): void
    {
        $helper = $this->helper();
        $this->actingAs($this->moderator())->get(route('moderator.schedules'))->assertOk()
            ->assertSee('name="shift_start" value="18:00"', false)->assertSee('name="shift_end" value="23:00"', false)
            ->assertSee('Duty hours start at 6:00 PM to 11:00 PM');
        $this->actingAs($helper->adviser->user)->get(route('adviser.schedule'))->assertOk()
            ->assertSee('name="shift_start" value="18:00"', false)->assertSee('name="shift_end" value="23:00"', false);
    }

    public function test_moderator_and_adviser_can_save_custom_hours_outside_six_to_eleven(): void
    {
        $helper = $this->helper();
        $this->actingAs($this->moderator())->post(route('moderator.schedules.store'), ['helper_id' => $helper->id,
            'event_date' => '2026-12-03', 'shift_start' => '13:00', 'shift_end' => '17:30'])->assertSessionHasNoErrors();
        $saved = HelperSchedule::where('helper_id', $helper->id)->whereDate('date', '2026-12-03')->firstOrFail();
        $this->assertSame('13:00', substr($saved->shift_start, 0, 5));
        $this->assertSame('17:30', substr($saved->shift_end, 0, 5));
        $this->assertSame('1:00 PM – 5:30 PM', $saved->shift_label);

        $this->actingAs($helper->adviser->user)->post(route('adviser.schedule.update'), ['helper_id' => $helper->id,
            'date' => '2026-12-04', 'shift_start' => '08:00', 'shift_end' => '12:00'])->assertSessionHasNoErrors();
        $this->assertSame('08:00', substr(HelperSchedule::where('helper_id', $helper->id)->whereDate('date', '2026-12-04')->value('shift_start'), 0, 5));

        // An Adviser form without times still saves the default 6:00 PM to 11:00 PM.
        $this->post(route('adviser.schedule.update'), ['helper_id' => $helper->id, 'date' => '2026-12-05'])->assertSessionHasNoErrors();
        $default = HelperSchedule::where('helper_id', $helper->id)->whereDate('date', '2026-12-05')->firstOrFail();
        $this->assertSame(['18:00', '23:00'], [substr($default->shift_start, 0, 5), substr($default->shift_end, 0, 5)]);
    }

    public function test_a_duty_the_adviser_schedules_for_today_puts_the_helper_on_duty_now(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 17:28', 'Asia/Manila')->utc());
        $helper = $this->helper();
        $this->actingAs($helper->adviser->user)->post(route('adviser.schedule.update'), ['helper_id' => $helper->id,
            'date' => '2026-12-02', 'shift_start' => '17:00', 'shift_end' => '23:00'])->assertSessionHasNoErrors();

        $this->assertNotNull(HelperSchedule::coveringShiftFor($helper->id));
        $this->assertNotContains('You are not on an official duty shift.', app(HelperEligibilityService::class)->reasons($helper->fresh()));
        $this->actingAs($helper->user)->get(route('helper.dashboard'))->assertOk()
            ->assertSee('Duty today')->assertDontSee('You are not on an official duty shift.')->assertDontSee('No duty scheduled today');
    }

    public function test_shift_must_end_after_it_starts_and_last_at_least_an_hour(): void
    {
        $helper = $this->helper();
        $this->actingAs($this->moderator());
        $this->post(route('moderator.schedules.store'), ['helper_id' => $helper->id, 'event_date' => '2026-12-03', 'shift_start' => '22:00', 'shift_end' => '02:00'])
            ->assertSessionHasErrors('shift_end');
        $this->post(route('moderator.schedules.store'), ['helper_id' => $helper->id, 'event_date' => '2026-12-03', 'shift_start' => '18:00', 'shift_end' => '18:45'])
            ->assertSessionHasErrors('shift_end');
        $this->assertDatabaseCount('helper_schedules', 0);
    }

    public function test_live_support_follows_open_shifts_and_stops_thirty_minutes_before_the_end(): void
    {
        $this->shift($this->helper(), '2026-12-02', '13:00', '17:00');
        $hours = app(OperatingHoursService::class);
        $this->assertFalse($hours->acceptsAssignments($this->at('2026-12-02 12:59')));
        $this->assertTrue($hours->acceptsAssignments($this->at('2026-12-02 13:00')));
        $this->assertTrue($hours->acceptsAssignments($this->at('2026-12-02 16:29')));
        $this->assertFalse($hours->acceptsAssignments($this->at('2026-12-02 16:30')));
        $this->assertFalse($hours->acceptsAssignments($this->at('2026-12-02 17:00')));
        $this->assertFalse($hours->acceptsAssignments($this->at('2026-12-03 14:00')));
    }

    public function test_when_service_is_closed_the_message_names_the_next_duty(): void
    {
        $this->shift($this->helper(), '2026-12-02', '18:00', '23:00');
        $message = app(OperatingHoursService::class)->message();
        $this->assertStringContainsString('usually 6:00 PM to 11:00 PM', $message);
        $this->assertStringContainsString('the next duty starts today at 6:00 PM', $message);
        $this->travelTo($this->at('2026-12-02 19:00')->utc());
        $this->assertStringNotContainsString('next duty starts', app(OperatingHoursService::class)->message());
    }

    public function test_a_helper_in_the_last_thirty_minutes_of_their_shift_gets_no_new_session(): void
    {
        $helper = $this->helper();
        $this->shift($helper, '2026-12-02', '18:00', '23:00');
        ReadinessCheck::create(['helper_id' => $helper->id, 'assessment_result' => 'ready', 'assessment_date' => now(), 'valid_until' => now()->addDay(), 'is_active' => true]);

        $this->travelTo($this->at('2026-12-02 22:00')->utc());
        $this->assertNotContains('Your duty shift ends within 30 minutes, so no new sessions are assigned.', app(HelperEligibilityService::class)->reasons($helper->fresh()));

        $this->travelTo($this->at('2026-12-02 22:40')->utc());
        $this->assertContains('Your duty shift ends within 30 minutes, so no new sessions are assigned.', app(HelperEligibilityService::class)->reasons($helper->fresh()));
        $this->assertNotNull(HelperSchedule::coveringShiftFor($helper->id), 'The Helper is still on duty and can finish current work.');
    }

    public function test_testing_mode_keeps_service_open_all_day(): void
    {
        config(['app.enforce_duty_hours' => false]);
        $this->assertTrue(app(OperatingHoursService::class)->acceptsAssignments($this->at('2026-12-06 03:00')));
    }
}
