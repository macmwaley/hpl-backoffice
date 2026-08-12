<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Confirms role/branch_id are actually usable at login time — the point of
 * this test file, not just "the page renders" (already covered by
 * AuthenticationTest::test_navigation_menu_can_be_rendered).
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_the_users_role(): void
    {
        $user = User::factory()->salesStaff()->create(['name' => 'Jane Sales']);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Jane Sales');
        $response->assertSee('sales staff');
    }

    public function test_dashboard_shows_own_branch_scope_for_branch_scoped_roles(): void
    {
        $branch = Branch::factory()->create(['code' => 'CBD']);
        $user = User::factory()->branchManager($branch)->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('CBD');
    }

    public function test_dashboard_shows_all_branches_scope_for_director(): void
    {
        $user = User::factory()->director()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('All branches');
    }

    public function test_dashboard_shows_new_quotation_link_for_roles_that_can_create(): void
    {
        $user = User::factory()->salesStaff()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertSee(route('quotations.create'));
    }
}
