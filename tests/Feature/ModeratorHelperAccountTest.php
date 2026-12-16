<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\StaffMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA: Moderators add Helpers and choose the supervising Adviser, who then verifies them. */
class ModeratorHelperAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.helper_documents_disk' => 'local']);
        \Illuminate\Support\Facades\Storage::fake('local');
    }

    private function moderator(): User
    {
        $user = User::factory()->create(['role' => 'moderator']);
        Moderator::create(['user_account_id' => $user->id, 'first_name' => 'Mod', 'last_name' => 'Erator', 'email' => $user->email]);

        return $user;
    }

    private function adviser(string $first = 'Maria', array $userState = []): Adviser
    {
        $user = User::factory()->create(['role' => 'adviser'] + $userState);

        return Adviser::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => 'Adviser', 'email' => $user->email]);
    }

    private function details(Adviser $adviser, string $email = 'new.helper@gmail.com'): array
    {
        return ['first_name' => 'Nina', 'last_name' => 'Reyes', 'email' => $email, 'adviser_id' => $adviser->id,
            'student_id' => 'S-'.substr(md5(strtolower($email)), 0, 8)];
    }

    public function test_moderator_sees_the_button_and_only_active_approved_advisers(): void
    {
        $this->adviser('Activeone');
        $this->adviser('Inactiveone', ['is_active' => false]);
        $this->adviser('Pendingone', ['is_active' => false, 'approval_status' => 'pending']);
        $moderator = $this->moderator();
        $this->actingAs($moderator)->get(route('moderator.manage'))->assertOk()->assertSee(route('moderator.helpers.create'), false);
        $this->get(route('moderator.helpers.create'))->assertOk()->assertSee('Activeone')->assertDontSee('Inactiveone')->assertDontSee('Pendingone');
    }

    public function test_moderator_creates_a_helper_pending_verification_under_the_chosen_adviser(): void
    {
        $adviser = $this->adviser();
        $moderator = $this->moderator();
        $this->actingAs($moderator)->post(route('moderator.helpers.store'), $this->details($adviser, 'Nina.Reyes@Gmail.com'))
            ->assertRedirect(route('moderator.manage'))->assertSessionHas('success');

        $user = User::where('email', 'nina.reyes@gmail.com')->firstOrFail();
        $this->assertSame('helper', $user->role);
        $this->assertTrue($user->is_active);
        $helper = Helper::where('user_account_id', $user->id)->firstOrFail();
        $this->assertSame($adviser->id, (int) $helper->adviser_id);
        $this->assertSame('pending', $helper->verification_status);
        $this->assertNull($helper->verified_at);
        $this->assertDatabaseHas('adviser_helper_assignments', ['helper_id' => $helper->id, 'adviser_id' => $adviser->id, 'actor_id' => $moderator->id, 'ended_at' => null]);
        $this->assertTrue(Notification::where('user_account_id', $adviser->user_account_id)->where('title', 'New Helper to verify')->where('link', '/adviser/helper/'.$helper->id)->exists());
        $this->assertTrue(Notification::where('user_account_id', $user->id)->where('title', 'Welcome to COMPASS')->exists());
        $this->assertStringContainsString('Set your password here', StaffMail::where('event_key', 'account-created-'.$user->id)->firstOrFail()->payload['message']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_account_created_by_moderator', 'user_account_id' => $moderator->id]);
    }

    public function test_the_chosen_adviser_can_verify_the_new_helper(): void
    {
        $adviser = $this->adviser();
        $this->actingAs($this->moderator())->post(route('moderator.helpers.store'), $this->details($adviser))->assertSessionHas('success');
        $helper = Helper::where('email', 'new.helper@gmail.com')->firstOrFail();
        $this->actingAs($adviser->user)->post(route('adviser.helper.verify', $helper->id), [
            'currently_enrolled' => '1', 'recognized_member' => '1', 'training_completed' => '1', 'qualification_evidence' => 'Student ID checked with the registrar.',
            'verification_document' => \Illuminate\Http\UploadedFile::fake()->image('certificate.png'),
        ])->assertSessionHas('success');
        $this->assertSame('verified', $helper->fresh()->verification_status);
    }

    public function test_inactive_pending_or_unknown_advisers_cannot_be_chosen(): void
    {
        $moderator = $this->moderator();
        foreach ([$this->adviser('Off', ['is_active' => false]), $this->adviser('Wait', ['is_active' => false, 'approval_status' => 'pending'])] as $i => $adviser) {
            $this->actingAs($moderator)->post(route('moderator.helpers.store'), $this->details($adviser, "h{$i}@gmail.com"))->assertSessionHasErrors('adviser_id');
        }
        $this->post(route('moderator.helpers.store'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'h9@gmail.com', 'student_id' => 'S-H9', 'adviser_id' => 999999])->assertSessionHasErrors('adviser_id');
        $this->post(route('moderator.helpers.store'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'h8@gmail.com', 'student_id' => 'S-H8'])->assertSessionHasErrors('adviser_id');
        $this->assertDatabaseCount('helpers', 0);
    }

    public function test_a_full_adviser_cannot_take_another_helper(): void
    {
        $adviser = $this->adviser();
        for ($i = 0; $i < Helper::MAX_HELPERS_PER_ADVISER; $i++) {
            $user = User::factory()->create(['role' => 'helper']);
            Helper::create(['user_account_id' => $user->id, 'adviser_id' => $adviser->id, 'first_name' => 'H'.$i, 'last_name' => 'X', 'email' => $user->email]);
        }
        $this->actingAs($this->moderator())->post(route('moderator.helpers.store'), $this->details($adviser))->assertSessionHasErrors('adviser_id');
        $this->assertDatabaseMissing('users', ['email' => 'new.helper@gmail.com']);
    }

    public function test_duplicate_email_is_refused(): void
    {
        $adviser = $this->adviser();
        User::factory()->create(['email' => 'new.helper@gmail.com']);
        $this->actingAs($this->moderator())->post(route('moderator.helpers.store'), $this->details($adviser, 'NEW.helper@gmail.com'))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('helpers', 0);
    }

    public function test_only_an_active_moderator_can_add_helpers(): void
    {
        $adviser = $this->adviser();
        foreach (['seeker', 'helper', 'adviser', 'professional', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->post(route('moderator.helpers.store'), $this->details($adviser, $role.'.h@gmail.com'))->assertForbidden();
        }
        $inactive = $this->moderator();
        $inactive->update(['is_active' => false]);
        $this->actingAs($inactive)->post(route('moderator.helpers.store'), $this->details($adviser, 'inactive.h@gmail.com'))->assertForbidden();
        $this->assertDatabaseCount('helpers', 0);
    }

    public function test_a_helper_with_the_same_name_is_refused(): void
    {
        $adviser = $this->adviser();
        $moderator = $this->moderator();
        $this->actingAs($moderator)->post(route('moderator.helpers.store'), $this->details($adviser, 'first@gmail.com'))->assertSessionHas('success');

        // Same name with different spacing and capital letters, new email and Student ID.
        $this->actingAs($moderator)->post(route('moderator.helpers.store'), ['first_name' => '  nina ', 'last_name' => 'REYES',
            'email' => 'second@gmail.com', 'student_id' => 'S-OTHER-2', 'adviser_id' => $adviser->id])
            ->assertSessionHasErrors(['first_name' => 'A Helper named Nina Reyes already exists. Check Manage Team before adding them again.']);
        $this->assertDatabaseCount('helpers', 1);
    }
}
