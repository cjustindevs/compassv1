<?php

namespace Tests\Feature\Admin;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin revisions: Create user asks for a Student ID only for Helpers; Edit profile matches that form. */
class UserFormsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function form(array $overrides = []): array
    {
        return $overrides + ['_dialog' => 'create-user-dialog', 'first_name' => 'New', 'last_name' => 'Person', 'email' => 'new.person@gmail.com',
            'role' => 'adviser', 'account_status' => 'active', 'password' => 'StrongPass!2026', 'password_confirmation' => 'StrongPass!2026'];
    }

    public function test_create_user_starts_with_the_role_and_hides_the_student_id(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.users'))->assertOk()
            ->assertSee('Role and access')->assertSee('Choose a role to see what this account needs.')->getContent();
        $this->assertMatchesRegularExpression('/<label class="admin-field" data-helper-only\s+hidden\s*>/', $html);
        $this->assertMatchesRegularExpression('/name="student_id"[^>]*disabled/', $html);
        $this->assertLessThan(strpos($html, 'name="first_name"'), strpos($html, 'data-create-role'));
        $this->assertStringContainsString('Helpers confirm their email with a code', $html);
    }

    public function test_helpers_need_a_student_id_and_other_roles_ignore_one(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.users.store'), $this->form(['role' => 'helper', 'email' => 'helper.one@gmail.com']))
            ->assertSessionHasErrors(['student_id' => "Enter the Helper's Student ID."]);
        // The form comes back with the Student ID showing because Helper was chosen.
        $html = $this->get(route('admin.users'))->getContent();
        $this->assertMatchesRegularExpression('/<label class="admin-field" data-helper-only\s*>/', $html);

        $this->post(route('admin.users.store'), $this->form(['role' => 'helper', 'email' => 'helper.one@gmail.com', 'student_id' => ' 2023-00123 ']))->assertSessionHasNoErrors();
        $this->assertSame('2023-00123', Helper::where('email', 'helper.one@gmail.com')->value('student_id'));

        $this->post(route('admin.users.store'), $this->form(['role' => 'adviser', 'student_id' => 'bad id!!']))->assertSessionHasNoErrors();
        $this->assertTrue(Adviser::where('email', 'new.person@gmail.com')->exists());
    }

    public function test_edit_profile_looks_like_the_create_form_with_a_separate_password_card(): void
    {
        $admin = $this->admin();
        $staff = User::factory()->create(['role' => 'adviser', 'email' => 'adv@gmail.com']);
        Adviser::create(['user_account_id' => $staff->id, 'first_name' => 'Ada', 'last_name' => 'Cruz', 'email' => $staff->email]);
        $html = $this->actingAs($admin)->get(route('admin.users.edit', $staff))->assertOk()
            ->assertSee('Edit profile')->assertSee('Profile details')->assertSee('Basic information')->assertSee('Save changes')
            ->assertSee('Password')->assertSee('Send reset link')->assertSee('Back to users')
            ->assertDontSee('admin-deactivate-button')->assertDontSee('name="student_id"', false)->getContent();
        // Save is the green primary button; role and status cannot be edited here.
        $this->assertMatchesRegularExpression('/class="admin-button admin-button-primary" type="submit">\s*<svg[^>]*>.*?<\/svg>\s*Save changes/s', $html);
        $this->assertMatchesRegularExpression('/value="Adviser" readonly/', $html);
        $this->assertMatchesRegularExpression('/value="Active" readonly/', $html);
        // The reset form is its own form, after the profile form closes.
        $this->assertGreaterThan(strpos($html, '</form>'), strpos($html, route('admin.users.password-reset', $staff)));
    }

    public function test_helper_student_id_can_be_edited_and_stays_unique(): void
    {
        $admin = $this->admin();
        $helperUser = User::factory()->create(['role' => 'helper', 'email' => 'h1@gmail.com']);
        $helper = Helper::create(['user_account_id' => $helperUser->id, 'first_name' => 'Hal', 'last_name' => 'One', 'email' => 'h1@gmail.com', 'student_id' => 'S-1']);
        $otherUser = User::factory()->create(['role' => 'helper', 'email' => 'h2@gmail.com']);
        Helper::create(['user_account_id' => $otherUser->id, 'first_name' => 'Hal', 'last_name' => 'Two', 'email' => 'h2@gmail.com', 'student_id' => 'S-2']);

        $this->actingAs($admin)->get(route('admin.users.edit', $helperUser))->assertOk()->assertSee('name="student_id"', false)->assertSee('value="S-1"', false);
        $base = ['first_name' => 'Hal', 'last_name' => 'One', 'email' => 'h1@gmail.com'];
        $this->patch(route('admin.users.update', $helperUser), $base + ['student_id' => 's-2'])
            ->assertSessionHasErrors(['student_id' => 'This Student ID already has a Helper account.']);
        $this->patch(route('admin.users.update', $helperUser), $base + ['student_id' => ''])->assertSessionHasErrors('student_id');
        $this->patch(route('admin.users.update', $helperUser), $base + ['student_id' => ' s-11 '])->assertSessionHasNoErrors();
        $this->assertSame('S-11', $helper->fresh()->student_id);

        // A Helper made before Student IDs were required can be saved without one.
        $oldUser = User::factory()->create(['role' => 'helper', 'email' => 'old@gmail.com']);
        Helper::create(['user_account_id' => $oldUser->id, 'first_name' => 'Old', 'last_name' => 'Helper', 'email' => 'old@gmail.com']);
        $this->patch(route('admin.users.update', $oldUser), ['first_name' => 'Older', 'last_name' => 'Helper', 'email' => 'old@gmail.com', 'student_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame('Older Helper', $oldUser->fresh()->name);
    }

    public function test_seeker_edit_keeps_identity_private_and_has_no_reset_form(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'QuietRiver1', 'pseudo_id' => 'p-1', 'account_created' => now()]);
        $this->actingAs($this->admin())->get(route('admin.users.edit', $seeker))->assertOk()
            ->assertSee('name="age"', false)->assertSee('private recovery email')
            ->assertDontSee('name="email"', false)->assertDontSee(route('admin.users.password-reset', $seeker), false);
    }
}
