<?php

namespace Tests\Feature\Auth;

use App\Models\HelpSeeker;
use App\Models\User;
use App\Services\AccountRecoveryService;
use App\Services\NicknameReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** A Seeker who forgot their nickname gets it at their private recovery email. */
class ForgotNicknameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['otp.delivery_driver' => 'resend', 'services.resend.key' => 'test-only-key',
            'mail.from.address' => 'compass@example.org', 'mail.from.name' => 'COMPASS']);
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'email-1'], 200)]);
    }

    private function seeker(string $alias = 'Mabini', string $recovery = 'private.me@gmail.com'): User
    {
        $recovery = app(AccountRecoveryService::class);
        $user = User::factory()->create(['role' => 'seeker', 'email' => strtolower($alias).'@compass.local',
            'recovery_email' => 'private.me@gmail.com', 'recovery_email_hash' => $recovery->emailHash('private.me@gmail.com')]);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => $alias]);

        return $user;
    }

    public function test_the_sign_in_page_explains_who_uses_what_and_links_to_the_nickname_page(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('Staff: sign in with your work email. Seekers: sign in with your nickname.')
            ->assertSee('Forgot your nickname?')->assertSee(route('nickname.request'), false);
        $this->get(route('nickname.request'))->assertOk()->assertSee('Enter the private email you added to your COMPASS account.');
    }

    public function test_a_seeker_gets_their_nickname_by_email_and_the_answer_is_always_the_same(): void
    {
        $this->seeker();
        Log::spy();

        $this->post(route('nickname.email'), ['email' => ' Private.Me@gmail.com '])->assertSessionHas('status', NicknameReminder::STATUS);
        Http::assertSent(function ($request) {
            $data = $request->data();

            return $data['to'] === ['private.me@gmail.com'] || $data['to'] === 'private.me@gmail.com'
                ? str_contains($data['html'], 'Your COMPASS nickname is <strong>Mabini</strong>') && str_contains($data['html'], '/login')
                : false;
        });
        $this->assertCount(1, Http::recorded());

        // Unknown and staff addresses get nothing, with the same answer.
        User::factory()->create(['role' => 'adviser', 'email' => 'staff.person@gmail.com']);
        foreach (['nobody@gmail.com', 'staff.person@gmail.com'] as $email) {
            $this->post(route('nickname.email'), ['email' => $email])->assertSessionHas('status', NicknameReminder::STATUS);
        }
        $this->assertCount(1, Http::recorded());
        Log::shouldNotHaveReceived('info');
    }

    public function test_requests_are_limited_to_three_an_hour(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post(route('nickname.email'), ['email' => 'someone'.$i.'@gmail.com'])->assertRedirect();
        }
        $this->post(route('nickname.email'), ['email' => 'someone4@gmail.com'])->assertStatus(429);
    }

    public function test_an_inactive_seeker_gets_nothing_and_delivery_failures_never_log_the_address(): void
    {
        $this->seeker()->update(['is_active' => false]);
        $this->post(route('nickname.email'), ['email' => 'private.me@gmail.com'])->assertSessionHas('status', NicknameReminder::STATUS);
        $this->assertCount(0, Http::recorded());

        User::query()->update(['is_active' => true]);
        config(['services.resend.key' => null]); // email cannot be sent
        Log::spy();
        app(NicknameReminder::class)->send('private.me@gmail.com');
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => ! str_contains(json_encode([$message, $context]), 'private.me'));
    }
}
