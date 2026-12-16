<?php

namespace Tests\Feature;

use App\Models\Helper;
use App\Models\HelperSchedule;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Removing a duty tells the Helper and their Adviser, and says who removed it. */
class DutyRemovedNoticeTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\SeekerWorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-02 09:00', 'Asia/Manila')->utc());
    }

    private function helper(): Helper
    {
        $user = User::factory()->create(['role' => 'helper']);
        $helper = Helper::create(['user_account_id' => $user->id, 'first_name' => 'Lea', 'last_name' => 'Fernandez', 'email' => $user->email,
            'status' => 'available', 'availability' => 'available', 'competency_level' => 4]);
        $this->verifiedHelperFixture($helper);
        $helper = $helper->fresh();
        $helper->adviser->user->update(['name' => 'Paolo Reyes']);

        return $helper;
    }

    private function moderator(): User
    {
        $user = User::factory()->create(['role' => 'moderator', 'name' => 'Mara Santos']);
        Moderator::create(['user_account_id' => $user->id, 'first_name' => 'Mara', 'last_name' => 'Santos', 'email' => $user->email]);

        return $user;
    }

    private function duty(Helper $helper, string $date, ?string $series = null): HelperSchedule
    {
        return HelperSchedule::create(['helper_id' => $helper->id, 'date' => $date, 'shift_start' => '17:00', 'shift_end' => '23:00',
            'is_active' => true, 'series_id' => $series, 'created_by' => $helper->user_account_id]);
    }

    public function test_a_moderator_removing_a_duty_tells_the_helper_and_the_adviser_who_removed_it(): void
    {
        $helper = $this->helper();
        $duty = $this->duty($helper, '2026-12-03');

        $this->actingAs($this->moderator())->post(route('moderator.schedules.destroy'), ['helper_id' => $helper->id, 'shift_id' => $duty->id, 'date' => '2026-12-03'])
            ->assertSessionHasNoErrors();

        $toHelper = Notification::where('user_account_id', $helper->user_account_id)->where('title', 'Duty removed')->sole();
        $this->assertSame('Your duty on Thu, Dec 3, 2026 (5:00 PM – 11:00 PM PHT) was removed by Moderator Mara Santos. Check your dashboard for your current schedule.', $toHelper->message);

        $toAdviser = Notification::where('user_account_id', $helper->adviser->user_account_id)->where('title', 'Helper duty removed')->sole();
        $this->assertSame('Moderator Mara Santos removed Lea Fernandez\'s duty on Thu, Dec 3, 2026 (5:00 PM – 11:00 PM PHT).', $toAdviser->message);
        $this->assertSame('/adviser/schedule?date=2026-12-03', $toAdviser->link);
        $this->assertSame('View the schedule', \App\Support\NotificationActionLabel::for($toAdviser->link, 'adviser'));
    }

    public function test_an_adviser_removing_their_helpers_duty_tells_the_helper_and_does_not_notify_themselves(): void
    {
        $helper = $this->helper();
        $duty = $this->duty($helper, '2026-12-03');

        $this->actingAs($helper->adviser->user)->post(route('adviser.schedule.destroy'), ['helper_id' => $helper->id, 'shift_id' => $duty->id, 'date' => '2026-12-03'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Your duty on Thu, Dec 3, 2026 (5:00 PM – 11:00 PM PHT) was removed by Adviser Paolo Reyes. Check your dashboard for your current schedule.',
            Notification::where('user_account_id', $helper->user_account_id)->where('title', 'Duty removed')->sole()->message);
        $this->assertSame(0, Notification::where('user_account_id', $helper->adviser->user_account_id)->where('title', 'Helper duty removed')->count());
    }

    public function test_removing_this_and_future_duties_sends_one_notice_each(): void
    {
        $helper = $this->helper();
        $first = $this->duty($helper, '2026-12-03', 'series-1');
        $this->duty($helper, '2026-12-10', 'series-1');
        $this->duty($helper, '2026-12-17', 'series-1');

        $this->actingAs($this->moderator())->post(route('moderator.schedules.destroy'), ['helper_id' => $helper->id, 'shift_id' => $first->id, 'date' => '2026-12-03', 'scope' => 'future'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Your 3 duties from Thu, Dec 3, 2026 onward were removed by Moderator Mara Santos. Check your dashboard for your current schedule.',
            Notification::where('user_account_id', $helper->user_account_id)->where('title', 'Duty removed')->sole()->message);
        $this->assertSame('Moderator Mara Santos removed 3 of Lea Fernandez\'s duties from Thu, Dec 3, 2026 onward.',
            Notification::where('user_account_id', $helper->adviser->user_account_id)->where('title', 'Helper duty removed')->sole()->message);
    }
}
