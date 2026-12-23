<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** COMPASS paper, Training Record Management: Helpers log training, their Adviser verifies it. */
class TrainingRecordTest extends TestCase
{
    use RefreshDatabase;

    private function team(): array
    {
        $au = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        $adviser = Adviser::create(['user_account_id' => $au->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $au->email]);
        $hu = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $helper = Helper::create(['user_account_id' => $hu->id, 'adviser_id' => $adviser->id, 'first_name' => 'Hal', 'last_name' => 'Helper', 'email' => $hu->email]);

        return [$au, $hu, $helper];
    }

    private function form(array $overrides = []): array
    {
        return $overrides + ['type' => 'seminar', 'title' => 'Psychological First Aid', 'provider' => 'DWCC Psychology Society',
            'completed_on' => now()->subDays(3)->toDateString(), 'hours' => '4', 'proof_note' => 'Certificate of attendance signed by the speaker.'];
    }

    public function test_helper_logs_training_and_the_adviser_verifies_it(): void
    {
        [$adviserUser, $helperUser, $helper] = $this->team();
        $this->actingAs($helperUser)->get(route('helper.training'))->assertOk()
            ->assertSee('Training records')->assertSee('Add training record')->assertSee('0.0');
        $this->post(route('helper.training-records.store'), $this->form())->assertRedirect()->assertSessionHas('success');
        $record = TrainingRecord::firstOrFail();
        $this->assertSame('pending', $record->status);
        $this->assertTrue(Notification::where('user_account_id', $adviserUser->id)->where('title', 'Training record to review')->exists());

        $this->actingAs($adviserUser)->get(route('adviser.training'))->assertOk()
            ->assertSee('Psychological First Aid')->assertSee('Hal Helper')->assertSee('Waiting for review')->assertSee('Verify');
        $this->patch(route('adviser.training-records.review', $record), ['decision' => 'verified'])->assertRedirect();
        $this->assertSame('verified', $record->fresh()->status);
        $this->assertSame($adviserUser->id, $record->fresh()->reviewed_by);
        $this->assertSame(4.0, TrainingRecord::verifiedHours($helper->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'training_record_verified']);
        $this->assertTrue(Notification::where('user_account_id', $helperUser->id)->where('title', 'Training record verified')->exists());

        $this->patch(route('adviser.training-records.review', $record), ['decision' => 'rejected', 'review_note' => 'Late'])->assertRedirect()->assertSessionHas('error');
        $this->actingAs($helperUser)->get(route('helper.training'))->assertOk()->assertSee('4.0')->assertSee('Verified');
    }

    public function test_rejecting_needs_a_reason_and_only_the_helpers_adviser_can_review(): void
    {
        [$adviserUser, $helperUser] = $this->team();
        [$otherAdviser] = $this->team();
        $this->actingAs($helperUser)->post(route('helper.training-records.store'), $this->form());
        $record = TrainingRecord::firstOrFail();

        $this->actingAs($otherAdviser)->patch(route('adviser.training-records.review', $record), ['decision' => 'verified'])->assertForbidden();
        $this->actingAs($adviserUser)->patch(route('adviser.training-records.review', $record), ['decision' => 'rejected'])->assertSessionHasErrors('review_note');
        $this->patch(route('adviser.training-records.review', $record), ['decision' => 'rejected', 'review_note' => 'No certificate attached.'])->assertRedirect();
        $this->assertSame('rejected', $record->fresh()->status);
        $this->assertSame(0.0, TrainingRecord::verifiedHours($record->helper_id));
    }

    public function test_helper_input_is_validated(): void
    {
        [, $helperUser] = $this->team();
        $this->actingAs($helperUser)->post(route('helper.training-records.store'), $this->form(['completed_on' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors(['completed_on' => 'The date cannot be in the future.']);
        $this->post(route('helper.training-records.store'), $this->form(['hours' => '0']))->assertSessionHasErrors('hours');
        $this->post(route('helper.training-records.store'), $this->form(['type' => 'party']))->assertSessionHasErrors('type');
        $this->post(route('helper.training-records.store'), $this->form(['proof_note' => '']))->assertSessionHasErrors('proof_note');
        $this->assertDatabaseCount('training_records', 0);

        foreach (['adviser', 'moderator', 'seeker'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]))
                ->post(route('helper.training-records.store'), $this->form())->assertForbidden();
        }
    }
}
