<?php

namespace Tests\Feature;

use App\Models\Helper;
use App\Models\HelperSchedule;
use App\Models\ReadinessCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The Adviser sidebar's second number counts the Adviser's Helpers who can take a session now. */
class AdviserSidebarAvailableTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    private function helper(string $first, bool $onShift, bool $ready, ?Helper $sameAdviserAs = null): Helper
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Helper', 'email' => $user->email,
            'status' => 'available', 'availability' => 'available', 'competency_level' => 4, 'max_concurrent_sessions' => 2,
            'adviser_id' => $sameAdviserAs?->adviser_id]);
        $this->verifiedHelperFixture($helper);
        if ($onShift) {
            HelperSchedule::create(['helper_id' => $helper->id, 'date' => '2026-12-16', 'shift_start' => '17:00', 'shift_end' => '23:00', 'is_active' => true, 'created_by' => $user->id]);
        }
        if ($ready) {
            ReadinessCheck::create(['helper_id' => $helper->id, 'assessment_result' => 'ready', 'assessment_date' => now(), 'valid_until' => now()->addHours(4),
                'emotionally_ready' => true, 'willing_to_listen' => true, 'stress_level' => 'low', 'availability_status' => 'available', 'is_active' => true]);
        }

        return $helper->fresh();
    }

    public function test_the_sidebar_counts_available_helpers_not_live_sessions(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 17:30', 'Asia/Manila')->utc());
        config(['app.enforce_duty_hours' => true, 'app.relax_duty_hours' => false]);
        $ready = $this->helper('Ready', true, true);
        $this->helper('Offshift', false, true, $ready);
        $this->helper('Notready', true, false, $ready);

        $this->assertTrue(app(\App\Services\HelperEligibilityService::class)->allows($ready));
        $html = $this->actingAs($ready->adviser->user)->get(route('adviser.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="availableHelpers"[^>]*>1<\/span>\s*<span class="label">Available<\/span>/', $html);
        $this->assertMatchesRegularExpression('/id="totalHelpers">3<\/span>/', $html);
    }
}
