<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The improved collapsible sidebar (rail styles and hover labels) loads on role pages and Admin pages. */
class SidebarRailAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_and_admin_pages_load_the_sidebar_rail_assets(): void
    {
        $adviser = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $adviser->id, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => $adviser->email]);
        $this->actingAs($adviser)->get(route('adviser.helpers'))->assertOk()
            ->assertSee('css/compass-sidebar.css', false)->assertSee('js/sidebar-rail.js', false)
            ->assertSee('id="sidebar"', false)->assertSee('id="sidebarToggle"', false);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.users'))->assertOk()
            ->assertSee('css/compass-sidebar.css', false)->assertSee('js/sidebar-rail.js', false)
            ->assertSee('id="adminSidebar"', false)->assertSee('id="adminSidebarToggle"', false);
    }
}
