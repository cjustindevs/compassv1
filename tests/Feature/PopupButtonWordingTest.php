<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use App\Support\NotificationActionLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Referral and emergency pop-ups: each button names where it goes, and Seekers never read "escalated". */
class PopupButtonWordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_destination_has_a_button_that_names_it(): void
    {
        $cases = [
            ['/seeker/referrals', 'seeker', 'View my referrals'],
            ['/session/chat', 'seeker', 'Back to chat'],
            ['/helper/chat/12', 'helper', 'Open chat'],
            ['/helper/chat/12?referral=1', 'helper', 'Open the referral form'],
            ['/adviser/emergencies/4', 'adviser', 'Open this emergency'],
            ['/moderator/emergency/cases/emergency_alerts/4', 'moderator', 'Open emergency coordination'],
            ['/adviser/referral/9', 'adviser', 'Open the referral'],
            ['/professional/referrals', 'professional', 'Open My Seekers'],
            ['/request/matching', 'seeker', 'Back to the waiting page'],
            ['/helper/cases', 'helper', 'Review the request'],
            ['/something/else', 'seeker', 'Open'],
            [null, 'seeker', 'Open'],
        ];
        foreach ($cases as [$link, $role, $label]) {
            $this->assertSame($label, NotificationActionLabel::for($link, $role), (string) $link);
        }
    }

    public function test_the_feed_sends_the_button_label_with_each_pop_up(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        Notification::create(['user_account_id' => $seeker->id, 'notification_type' => 'referral', 'title' => 'Your Helper suggested professional support',
            'message' => 'An Adviser will review it first.', 'link' => '/seeker/referrals']);

        $this->actingAs($seeker)->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonPath('fresh.0.open_label', 'View my referrals');
    }

    public function test_seeker_and_helper_notices_use_the_new_wording(): void
    {
        $helperController = file_get_contents(app_path('Http/Controllers/Helper/HelperSessionController.php'));
        $this->assertStringContainsString("'title' => 'Your Helper suggested professional support'", $helperController);
        $this->assertStringContainsString("'link' => '/seeker/referrals'", $helperController);
        $this->assertStringContainsString("'title' => 'Your Helper asked staff for extra support'", $helperController);
        $this->assertStringNotContainsString('has been escalated', $helperController);
        $this->assertStringContainsString("'title'=>'Consider a referral for this Seeker'", file_get_contents(app_path('Services/SeekerWorkflowService.php')));
        // Dec 23: the emergency page sends the urgent referral itself; it no longer asks the Helper for one.
        $this->assertStringNotContainsString('Your Adviser needs a referral recommendation', file_get_contents(app_path('Http/Controllers/Adviser/AdviserEmergencyController.php')));
    }
}
