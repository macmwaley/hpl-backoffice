<?php

namespace Tests\Feature\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cases #28-37 of the Policy Test Case Matrix (User Management section).
 */
class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Branch $rivers;

    protected User $director;

    protected User $itOfficer;

    protected User $managerCbd;

    protected User $managerRivers;

    protected User $salesCbd;

    protected User $storekeeperCbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->rivers = Branch::factory()->create(['code' => '2RV']);

        $this->director = User::factory()->director()->create();
        $this->itOfficer = User::factory()->itOfficer()->create();
        $this->managerCbd = User::factory()->branchManager($this->cbd)->create();
        $this->managerRivers = User::factory()->branchManager($this->rivers)->create();
        $this->salesCbd = User::factory()->salesStaff($this->cbd)->create();
        $this->storekeeperCbd = User::factory()->storekeeper($this->cbd)->create();
    }

    /** #28/#29 viewAny is an ability check; branch scoping of the actual list is a query concern (see #44-47 discussion). */
    public function test_branch_manager_can_view_staff_lists(): void
    {
        $this->assertTrue($this->managerCbd->can('viewAny', User::class));
    }

    /** #30 Branch Manager: create a Sales Staff account for own branch. */
    public function test_branch_manager_can_create_sales_staff_for_own_branch(): void
    {
        $this->assertTrue($this->managerCbd->can('create', [User::class, 'sales_staff']));
    }

    /** #31 Branch Manager: create a Storekeeper account for own branch. */
    public function test_branch_manager_can_create_storekeeper_for_own_branch(): void
    {
        $this->assertTrue($this->managerCbd->can('create', [User::class, 'storekeeper']));
    }

    /** #32 Branch Manager: cannot create a peer-level Branch Manager account. */
    public function test_branch_manager_cannot_create_another_branch_manager(): void
    {
        $this->assertFalse($this->managerCbd->can('create', [User::class, 'branch_manager']));
    }

    /** #33 Branch Manager: cannot create Director or IT Officer accounts. */
    public function test_branch_manager_cannot_create_director_or_it_officer(): void
    {
        $this->assertFalse($this->managerCbd->can('create', [User::class, 'director']));
        $this->assertFalse($this->managerCbd->can('create', [User::class, 'it_officer']));
    }

    /** #34 Branch Manager: cannot update a staff account belonging to another branch. */
    public function test_branch_manager_cannot_update_staff_from_another_branch(): void
    {
        $riversStaff = User::factory()->salesStaff($this->rivers)->create();

        $this->assertFalse($this->managerCbd->can('update', $riversStaff));
    }

    /** #34 (view side): same restriction applies to viewing a specific staff record. */
    public function test_branch_manager_cannot_view_staff_from_another_branch(): void
    {
        $riversStaff = User::factory()->salesStaff($this->rivers)->create();

        $this->assertFalse($this->managerCbd->can('view', $riversStaff));
    }

    /** #35 Director: create any role, any branch. */
    public function test_director_can_create_any_role(): void
    {
        foreach (['director', 'it_officer', 'branch_manager', 'sales_staff', 'storekeeper'] as $role) {
            $this->assertTrue($this->director->can('create', [User::class, $role]), "director should be able to create role={$role}");
        }
    }

    /** #36 IT Officer: create any role, any branch. */
    public function test_it_officer_can_create_any_role(): void
    {
        foreach (['director', 'it_officer', 'branch_manager', 'sales_staff', 'storekeeper'] as $role) {
            $this->assertTrue($this->itOfficer->can('create', [User::class, $role]), "it_officer should be able to create role={$role}");
        }
    }

    /** #37 Sales Staff / Storekeeper: no user-management access at all. */
    public function test_sales_staff_and_storekeeper_have_no_user_management_access(): void
    {
        foreach ([$this->salesCbd, $this->storekeeperCbd] as $user) {
            $this->assertFalse($user->can('viewAny', User::class));
            $this->assertFalse($user->can('create', [User::class, 'sales_staff']));
            $this->assertFalse($user->can('update', $this->managerCbd));
        }
    }

    /** Own-branch update is allowed for the right target roles (companion to #30/#31, via update()). */
    public function test_branch_manager_can_update_own_branch_sales_staff_and_storekeeper(): void
    {
        $this->assertTrue($this->managerCbd->can('update', $this->salesCbd));
        $this->assertTrue($this->managerCbd->can('update', $this->storekeeperCbd));
    }

    /** #32/#33 also apply to update, not just create: peers/superiors can't be edited even within the same branch. */
    public function test_branch_manager_cannot_update_a_peer_or_superior_even_in_own_branch(): void
    {
        $peerManager = User::factory()->branchManager($this->cbd)->create();

        $this->assertFalse($this->managerCbd->can('update', $peerManager));
        $this->assertFalse($this->managerCbd->can('update', $this->director));
    }
}
