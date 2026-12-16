<?php

namespace Tests\Feature;

use App\Models\Helper;
use App\Models\HelperSchedule;
use App\Models\User;
use App\Services\HelperEligibilityService;
use App\Services\HelperReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Passing readiness in the 30 minutes before a duty tells the Helper they are ready, not that they failed. */
class ReadinessBeforeShiftTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    private function helperWithDuty(): User
    {
        config(['app.enforce_duty_hours' => true, 'app.relax_duty_hours' => false]);
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true, 'email_verified_at' => now()]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Lea', 'last_name' => 'Fernandez', 'email' => $user->email,
            'status' => 'offline', 'availability' => 'unavailable', 'competency_level' => 4, 'max_concurrent_sessions' => 2]);
        $this->verifiedHelperFixture($helper);
        HelperSchedule::create(['helper_id' => $helper->id, 'date' => '2026-12-16', 'shift_start' => '17:00', 'shift_end' => '23:00', 'is_active' => true, 'created_by' => $user->id]);

        return $user;
    }

    private function passReadiness(User $user)
    {
        return $this->actingAs($user)->post(route('helper.readiness.store'), ['readiness_form_version' => HelperReadinessService::GROUPED_VERSION,
            'listener_skills_ready' => '1', 'emotionally_ready' => '1', 'willing_to_listen' => '1', 'stress_level' => 'low',
            'availability_status' => 'available', 'exercise_completed' => 'completed']);
    }

    public function test_passing_before_the_duty_starts_says_when_sessions_can_reach_them(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 16:45', 'Asia/Manila')->utc());
        $user = $this->helperWithDuty();

        $this->passReadiness($user)->assertRedirect(route('helper.dashboard'))
            ->assertSessionHas('success', 'Readiness passed. You\'ll be available for sessions when your duty starts at 5:00 PM PHT.');

        $this->actingAs($user->fresh())->get(route('helper.dashboard'))->assertOk()
            ->assertSee('You\'re ready. Sessions can reach you when your duty starts at 5:00 PM PHT.', false)
            ->assertDontSee('You can\'t take sessions yet', false);

        // When the duty starts they can take sessions, with nothing else to do.
        $this->travelTo(Carbon::parse('2026-12-16 17:01', 'Asia/Manila')->utc());
        $helper = $user->fresh()->helper;
        $this->assertSame([], app(HelperEligibilityService::class)->reasons($helper));
        $this->actingAs($user->fresh())->get(route('helper.dashboard'))->assertOk()
            ->assertDontSee('You can\'t take sessions yet', false)->assertDontSee('Sessions can reach you when your duty starts', false);
    }

    public function test_passing_during_the_duty_still_says_they_are_available(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 17:28', 'Asia/Manila')->utc());
        $user = $this->helperWithDuty();

        $this->passReadiness($user)->assertSessionHas('success', 'Readiness saved. You are available for matching.');
        $this->assertSame('available', $user->fresh()->helper->status);
    }
}
