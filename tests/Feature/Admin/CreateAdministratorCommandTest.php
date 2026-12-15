<?php

namespace Tests\Feature\Admin;

use App\Models\SystemAdministrator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdministratorCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PROMPT = 'Password (8+ characters with upper and lower case, a number and a symbol)';

    public function test_it_creates_an_active_administrator_with_a_hidden_password(): void
    {
        $this->artisan('compass:create-admin', ['email' => 'CompassAdmin@compass.local'])
            ->expectsQuestion(self::PROMPT, 'Synthetic#Pass1')
            ->expectsQuestion('Type the password again', 'Synthetic#Pass1')
            ->expectsOutputToContain('Administrator created: compassadmin@compass.local')
            ->assertSuccessful();

        $user = User::where('email', 'compassadmin@compass.local')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('approved', $user->approval_status);
        $this->assertTrue(Hash::check('Synthetic#Pass1', $user->password));
        $this->assertNull($user->two_factor_confirmed_at, 'Two-factor is set up at the first sign-in.');
        $this->assertTrue(SystemAdministrator::where('user_account_id', $user->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_created', 'target_id' => $user->id]);

        $this->post('/login', ['email' => 'compassadmin@compass.local', 'password' => 'Synthetic#Pass1']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_it_never_changes_an_existing_account_or_accepts_a_weak_or_mismatched_password(): void
    {
        $existing = User::factory()->create(['email' => 'taken@compass.local', 'role' => 'seeker', 'password' => 'Original#Pass1']);
        $this->artisan('compass:create-admin', ['email' => 'taken@compass.local'])->assertFailed();
        $this->assertSame('seeker', $existing->fresh()->role);
        $this->assertTrue(Hash::check('Original#Pass1', $existing->fresh()->password));

        $this->artisan('compass:create-admin', ['email' => 'weak@compass.local'])
            ->expectsQuestion(self::PROMPT, 'short')->assertFailed();
        $this->artisan('compass:create-admin', ['email' => 'typo@compass.local'])
            ->expectsQuestion(self::PROMPT, 'Synthetic#Pass1')
            ->expectsQuestion('Type the password again', 'Synthetic#Pass2')->assertFailed();
        $this->assertFalse(User::whereIn('email', ['weak@compass.local', 'typo@compass.local'])->exists());
    }
}
