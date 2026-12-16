<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The staff emergency pop-up: each role's button says where it goes, and closing it is not acknowledging. */
class StaffEmergencyPopupWordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_sees_its_own_open_button_and_the_close_wording(): void
    {
        $this->withoutVite();
        $adviser = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $adviser->id, 'first_name' => 'Paolo', 'last_name' => 'Reyes', 'email' => $adviser->email]);
        $html = view('partials.emergency-notice')->with([])->render();
        $this->assertSame('', trim($html), 'Nobody signed in: no pop-up.');

        foreach (['adviser' => 'Open this emergency', 'moderator' => 'Open emergency queue', 'professional' => 'Review assigned referral'] as $role => $label) {
            $user = $role === 'adviser' ? $adviser : User::factory()->create(['role' => $role]);
            $this->actingAs($user);
            $html = html_entity_decode(view('partials.emergency-notice')->render(), ENT_QUOTES);
            $this->assertStringContainsString('"openLabel":"'.$label.'"', $html, $role);
            $this->assertStringContainsString('Close for now', $html);
            $this->assertStringContainsString("Closing this doesn't acknowledge the emergency. The alert stays in your notifications.", $html);
            $this->assertStringNotContainsString('Acknowledge alert', $html);
        }
    }

    public function test_closing_the_pop_up_only_hides_it_and_does_not_acknowledge_the_case(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/EmergencyNoticeController.php'));
        preg_match('/public function dismiss.*?\n    }\n/s', $controller, $dismiss);
        $this->assertStringContainsString("'popup_dismissed_at' => now()", $dismiss[0]);
        $this->assertStringNotContainsString('acknowledged_at', $dismiss[0]);
    }
}
