<?php

namespace Tests\Feature;

use App\Models\SystemAdministrator;
use App\Models\User;
use Database\Seeders\DemoAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecondAdminAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_second_admin_account_is_created_once_with_its_profile(): void
    {
        $first = DemoAccountsSeeder::ensureAdmin();
        $again = DemoAccountsSeeder::ensureAdmin();

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, User::where('email', 'admin@compass.local')->count());
        $this->assertSame('admin', $first->role);
        $this->assertTrue((bool) $first->is_active);
        $this->assertTrue(Hash::check('Admin@123', $first->fresh()->password));
        $this->assertSame(1, SystemAdministrator::where('user_account_id', $first->id)->count());
    }

    public function test_an_existing_account_keeps_its_password(): void
    {
        $existing = User::factory()->create(['email' => 'admin@compass.local', 'role' => 'admin', 'password' => 'Something-else-9']);

        DemoAccountsSeeder::ensureAdmin();

        $this->assertTrue(Hash::check('Something-else-9', $existing->fresh()->password));
    }

    public function test_the_new_admin_can_sign_in_and_is_sent_to_two_factor_setup(): void
    {
        config(['compass.admin_two_factor_required' => true]);
        DemoAccountsSeeder::ensureAdmin();

        $this->post(route('login'), ['email' => 'admin@compass.local', 'password' => 'Admin@123']);
        $this->assertAuthenticated();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor'));
    }
}
