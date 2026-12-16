<?php

namespace Tests\Feature\Auth;

use App\Models\Adviser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** A reset link opened in a browser where someone is signed in asks them to sign out first. */
class ResetLinkWhileSignedInTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'BrandNew!Pass2026';

    public function test_a_signed_in_person_is_asked_to_sign_out_and_then_the_same_link_works(): void
    {
        $this->withoutVite();
        $target = User::factory()->create(['role' => 'adviser', 'email' => 'paolo@gmail.com']);
        Adviser::create(['user_account_id' => $target->id, 'first_name' => 'Paolo', 'last_name' => 'Reyes', 'email' => $target->email]);
        $token = Password::broker()->createToken($target);
        $other = User::factory()->create(['role' => 'moderator', 'name' => 'Mona Cruz']);

        $this->actingAs($other)->get(route('password.reset', ['token' => $token, 'email' => $target->email]))->assertOk()
            ->assertSee("You're signed in as Mona Cruz (Moderator) in this browser. Sign out to set the new password for this reset link.", false)
            ->assertSee('Sign out and continue')->assertDontSee('name="password"', false);

        // Submitting the form while signed in changes nothing.
        $this->post(route('password.store'), ['token' => $token, 'email' => $target->email, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertRedirect(route('password.reset', ['token' => $token, 'email' => $target->email]));
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $target->fresh()->password));

        $this->post(route('password.reset.signout', ['token' => $token]), ['email' => $target->email])
            ->assertRedirect(route('password.reset', ['token' => $token, 'email' => $target->email]));
        $this->assertGuest();

        $this->get(route('password.reset', ['token' => $token, 'email' => $target->email]))->assertOk()->assertSee('name="password"', false);
        $this->post(route('password.store'), ['token' => $token, 'email' => $target->email, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $target->fresh()->password));
    }

    public function test_signed_out_visitors_see_the_form_directly(): void
    {
        $user = User::factory()->create(['role' => 'moderator']);
        $this->get(route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]))
            ->assertOk()->assertSee('Choose a new password')->assertDontSee('Sign out and continue');
    }
}
