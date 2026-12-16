<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** COMPASS paper, Duplicate Registration Validation: unique Student ID and a confirmed email for Helpers. */
class HelperRegistrationValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.helper_documents_disk' => 'local']);
        \Illuminate\Support\Facades\Storage::fake('local');
    }

    private function adviser(): User
    {
        $user = User::factory()->create(['role' => 'adviser', 'is_active' => true]);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Ada', 'last_name' => 'Adviser', 'email' => $user->email]);

        return $user;
    }

    private function helperForm(array $overrides = []): array
    {
        return $overrides + ['first_name' => 'Hal', 'last_name' => 'Helper', 'email' => 'hal.helper@gmail.com', 'student_id' => ' 2021-00123 ',
            'currently_enrolled' => '1', 'recognized_member' => '1', 'training_completed' => '1',
            'qualification_evidence' => 'Checked the enrollment list and training certificate.', 'verification_document' => \Illuminate\Http\UploadedFile::fake()->image('certificate.png')];
    }

    public function test_adviser_must_give_a_unique_student_id(): void
    {
        $this->actingAs($this->adviser());
        $this->post(route('adviser.helpers.store'), $this->helperForm(['student_id' => '']))->assertSessionHasErrors('student_id');
        $this->post(route('adviser.helpers.store'), $this->helperForm())->assertSessionHasNoErrors();
        $this->assertSame('2021-00123', Helper::firstOrFail()->student_id);

        $this->post(route('adviser.helpers.store'), $this->helperForm(['email' => 'second@gmail.com', 'student_id' => '2021-00123']))
            ->assertSessionHasErrors(['student_id' => 'This Student ID already has a Helper account.']);
        // A different person (same-name Helpers are refused separately) with a new Student ID is accepted.
        $this->post(route('adviser.helpers.store'), $this->helperForm(['first_name' => 'Hana', 'email' => 'third@gmail.com', 'student_id' => '2021-00124']))->assertSessionHasNoErrors();
        $this->assertSame(2, Helper::count());
    }

    public function test_moderator_must_give_a_unique_student_id(): void
    {
        $adviser = Adviser::where('user_account_id', $this->adviser()->id)->firstOrFail();
        $moderator = User::factory()->create(['role' => 'moderator', 'is_active' => true]);
        Helper::create(['user_account_id' => User::factory()->create(['role' => 'helper'])->id, 'adviser_id' => $adviser->id,
            'first_name' => 'Old', 'last_name' => 'Helper', 'email' => 'old@gmail.com', 'student_id' => 'S-1']);
        $this->actingAs($moderator)->post(route('moderator.helpers.store'), ['first_name' => 'New', 'last_name' => 'Helper', 'email' => 'new@gmail.com', 'adviser_id' => $adviser->id, 'student_id' => 's-1'])
            ->assertSessionHasErrors('student_id');
        $this->post(route('moderator.helpers.store'), ['first_name' => 'New', 'last_name' => 'Helper', 'email' => 'new@gmail.com', 'adviser_id' => $adviser->id, 'student_id' => 'S-2'])
            ->assertSessionHasNoErrors();
        $this->assertSame('S-2', Helper::where('email', 'new@gmail.com')->value('student_id'));
    }

    public function test_new_helper_email_is_confirmed_by_the_set_password_link(): void
    {
        $this->actingAs($this->adviser());
        $this->post(route('adviser.helpers.store'), $this->helperForm())->assertSessionHasNoErrors();
        $user = User::where('email', 'hal.helper@gmail.com')->firstOrFail();
        $this->assertNull($user->email_verified_at, 'Not confirmed until the Helper proves they own the email.');

        auth()->logout();
        $token = Password::broker()->createToken($user);
        $this->post(route('password.store'), ['token' => $token, 'email' => $user->email, 'password' => 'StrongPass!2026', 'password_confirmation' => 'StrongPass!2026'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_helper_with_unconfirmed_email_must_enter_the_code_before_working(): void
    {
        Mail::fake();
        $adviser = Adviser::where('user_account_id', $this->adviser()->id)->firstOrFail();
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true, 'email_verified_at' => null]);
        Helper::create(['user_account_id' => $user->id, 'adviser_id' => $adviser->id, 'first_name' => 'Hal', 'last_name' => 'Helper', 'email' => $user->email, 'student_id' => 'S-9']);

        $this->actingAs($user)->get(route('helper.dashboard'))->assertRedirect(route('helper.email-confirm'));
        $this->get(route('helper.email-confirm'))->assertOk()->assertSee('Confirm your email')->assertSee($user->email);
        $state = Cache::get('helper-email-code:'.$user->id);
        $this->assertNotNull($state, 'Opening the page sends the first code.');

        $this->post(route('helper.email-confirm.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);

        // Replace the stored code with a known one to finish the flow.
        Cache::put('helper-email-code:'.$user->id, ['hash' => \Illuminate\Support\Facades\Hash::make('123456'), 'attempts' => 0], now()->addMinutes(10));
        $this->post(route('helper.email-confirm.store'), ['code' => '123 456'])->assertRedirect(route('helper.dashboard'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'helper_email_confirmed']);
        $this->get(route('helper.dashboard'))->assertOk();
    }

    public function test_too_many_wrong_codes_need_a_new_code(): void
    {
        $user = User::factory()->create(['role' => 'helper', 'is_active' => true, 'email_verified_at' => null]);
        Cache::put('helper-email-code:'.$user->id, ['hash' => \Illuminate\Support\Facades\Hash::make('123456'), 'attempts' => 5], now()->addMinutes(10));
        $this->actingAs($user)->post(route('helper.email-confirm.store'), ['code' => '123456'])
            ->assertSessionHasErrors(['code' => 'Too many wrong codes. Send a new code.']);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_confirmed_helpers_skip_the_confirmation_page(): void
    {
        $helper = User::factory()->create(['role' => 'helper', 'is_active' => true]);
        $this->actingAs($helper)->get(route('helper.email-confirm'))->assertRedirect(route('helper.dashboard'));
    }
}
