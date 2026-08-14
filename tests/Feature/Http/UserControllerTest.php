<?php

namespace Tests\Feature\Http;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * User Management — the permission matrix from UserPolicyTest (already
 * covered at the policy-unit level) exercised end-to-end through the actual
 * controller/routes, plus the deactivate/reactivate login-blocking behavior
 * (AuthenticationTest::test_deactivated_users_cannot_authenticate's pattern,
 * applied both directions) and the create/edit forms' role-dropdown scoping.
 */
class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Branch $rivers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->rivers = Branch::factory()->create(['code' => '2RV']);
    }

    // --- Branch Manager: create ---------------------------------------

    public function test_branch_manager_can_create_sales_staff_for_own_branch(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $response = $this->actingAs($manager)->post(route('users.store'), [
            'name' => 'New Sales Staff',
            'email' => 'newsales@example.com',
            'password' => 'password123',
            'role' => 'sales_staff',
            'branch_id' => $this->cbd->id,
        ]);

        $response->assertRedirect(route('users.index'));

        $created = User::where('email', 'newsales@example.com')->sole();
        $this->assertSame('sales_staff', $created->role);
        $this->assertSame($this->cbd->id, $created->branch_id);
    }

    public function test_branch_manager_can_create_storekeeper_for_own_branch(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $this->actingAs($manager)->post(route('users.store'), [
            'name' => 'New Storekeeper',
            'email' => 'newstorekeeper@example.com',
            'password' => 'password123',
            'role' => 'storekeeper',
            'branch_id' => $this->cbd->id,
        ])->assertRedirect(route('users.index'));

        $this->assertSame('storekeeper', User::where('email', 'newstorekeeper@example.com')->value('role'));
    }

    public function test_branch_manager_cannot_create_for_another_branch(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $this->actingAs($manager)->post(route('users.store'), [
            'name' => 'Cross Branch Staff',
            'email' => 'crossbranch@example.com',
            'password' => 'password123',
            'role' => 'sales_staff',
            'branch_id' => $this->rivers->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'crossbranch@example.com']);
    }

    public function test_branch_manager_cannot_create_a_manager_director_or_it_officer(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        foreach (['branch_manager', 'director', 'it_officer'] as $role) {
            $this->actingAs($manager)->post(route('users.store'), [
                'name' => 'Should Not Be Created',
                'email' => "notcreated-{$role}@example.com",
                'password' => 'password123',
                'role' => $role,
                'branch_id' => $this->cbd->id,
            ])->assertForbidden();

            $this->assertDatabaseMissing('users', ['email' => "notcreated-{$role}@example.com"]);
        }
    }

    /** The dropdown itself must not offer a role a Branch Manager can't assign, not just reject it after the fact. */
    public function test_branch_managers_create_form_only_offers_assignable_roles(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $response = $this->actingAs($manager)->get(route('users.create'));

        $response->assertOk();
        $response->assertSee('value="sales_staff"', false);
        $response->assertSee('value="storekeeper"', false);
        $response->assertDontSee('value="branch_manager"', false);
        $response->assertDontSee('value="director"', false);
        $response->assertDontSee('value="it_officer"', false);
    }

    /** Same principle applied to branch scope: only their own branch should be offered. */
    public function test_branch_managers_create_form_only_offers_their_own_branch(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $response = $this->actingAs($manager)->get(route('users.create'));

        $response->assertOk();
        $response->assertSee($this->cbd->code);
        $response->assertDontSee($this->rivers->code);
    }

    // --- Director / IT Officer: create ---------------------------------

    public function test_director_can_create_any_role(): void
    {
        $director = User::factory()->director()->create();

        foreach (['director', 'it_officer', 'branch_manager', 'sales_staff', 'storekeeper'] as $i => $role) {
            $branchId = in_array($role, ['director', 'it_officer'], true) ? null : $this->cbd->id;

            $this->actingAs($director)->post(route('users.store'), [
                'name' => "Role Test {$i}",
                'email' => "roletest{$i}@example.com",
                'password' => 'password123',
                'role' => $role,
                'branch_id' => $branchId,
            ])->assertRedirect(route('users.index'));

            $created = User::where('email', "roletest{$i}@example.com")->sole();
            $this->assertSame($role, $created->role);
            $this->assertSame($branchId, $created->branch_id);
        }
    }

    public function test_it_officer_can_create_any_role(): void
    {
        $itOfficer = User::factory()->itOfficer()->create();

        $this->actingAs($itOfficer)->post(route('users.store'), [
            'name' => 'New Branch Manager',
            'email' => 'newmanager@example.com',
            'password' => 'password123',
            'role' => 'branch_manager',
            'branch_id' => $this->rivers->id,
        ])->assertRedirect(route('users.index'));

        $created = User::where('email', 'newmanager@example.com')->sole();
        $this->assertSame('branch_manager', $created->role);
        $this->assertSame($this->rivers->id, $created->branch_id);
    }

    // --- Sales Staff / Storekeeper: no access ---------------------------

    public function test_sales_staff_and_storekeeper_have_no_access(): void
    {
        foreach ([User::factory()->salesStaff($this->cbd)->create(), User::factory()->storekeeper($this->cbd)->create()] as $user) {
            $this->actingAs($user)->get(route('users.index'))->assertForbidden();
            $this->actingAs($user)->get(route('users.create'))->assertForbidden();
            $this->actingAs($user)->post(route('users.store'), [
                'name' => 'Nope', 'email' => 'nope-'.$user->id.'@example.com', 'password' => 'password123',
                'role' => 'sales_staff', 'branch_id' => $this->cbd->id,
            ])->assertForbidden();
        }
    }

    // --- Index scoping ---------------------------------------------------

    public function test_branch_manager_only_sees_own_branchs_staff_in_the_index(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create(['name' => 'CBD Manager']);
        $cbdStaff = User::factory()->salesStaff($this->cbd)->create(['name' => 'CBD Staff Member']);
        $riversStaff = User::factory()->salesStaff($this->rivers)->create(['name' => 'Rivers Staff Member']);

        $response = $this->actingAs($manager)->get(route('users.index'));

        $response->assertOk();
        $response->assertSee('CBD Staff Member');
        $response->assertDontSee('Rivers Staff Member');
    }

    public function test_director_sees_all_branches_staff_in_the_index(): void
    {
        $director = User::factory()->director()->create();
        User::factory()->salesStaff($this->cbd)->create(['name' => 'CBD Staff Member']);
        User::factory()->salesStaff($this->rivers)->create(['name' => 'Rivers Staff Member']);

        $response = $this->actingAs($director)->get(route('users.index'));

        $response->assertOk();
        $response->assertSee('CBD Staff Member');
        $response->assertSee('Rivers Staff Member');
    }

    // --- Update ------------------------------------------------------------

    public function test_branch_manager_can_update_own_branch_staff(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create(['name' => 'Old Name']);

        $this->actingAs($manager)->put(route('users.update', $staff), [
            'name' => 'New Name',
            'email' => $staff->email,
            'password' => '',
            'role' => 'storekeeper',
            'branch_id' => $this->cbd->id,
        ])->assertRedirect(route('users.index'));

        $staff->refresh();
        $this->assertSame('New Name', $staff->name);
        $this->assertSame('storekeeper', $staff->role);
    }

    public function test_branch_manager_cannot_update_staff_from_another_branch(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $riversStaff = User::factory()->salesStaff($this->rivers)->create();

        $this->actingAs($manager)->get(route('users.edit', $riversStaff))->assertForbidden();

        $this->actingAs($manager)->put(route('users.update', $riversStaff), [
            'name' => 'Hijacked',
            'email' => $riversStaff->email,
            'password' => '',
            'role' => 'sales_staff',
            'branch_id' => $this->rivers->id,
        ])->assertForbidden();
    }

    public function test_branch_manager_cannot_promote_staff_to_branch_manager(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();

        $this->actingAs($manager)->put(route('users.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'password' => '',
            'role' => 'branch_manager',
            'branch_id' => $this->cbd->id,
        ])->assertForbidden();

        $this->assertSame('sales_staff', $staff->fresh()->role);
    }

    public function test_password_is_left_unchanged_when_left_blank_on_update(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();
        $originalHash = $staff->password;

        $this->actingAs($manager)->put(route('users.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'password' => '',
            'role' => 'sales_staff',
            'branch_id' => $this->cbd->id,
        ])->assertRedirect(route('users.index'));

        $this->assertSame($originalHash, $staff->fresh()->password);
    }

    // --- Deactivate / reactivate: actually blocks/restores login -----------

    public function test_deactivating_a_user_blocks_their_login(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();

        $this->actingAs($manager)->post(route('users.deactivate', $staff))->assertRedirect();
        $this->assertFalse($staff->fresh()->active);

        // actingAs() leaves $manager authenticated for the rest of the test
        // — log out before asserting the deactivated staff member can't log
        // in, or assertGuest() below would fail on the manager's session.
        Volt::test('layout.navigation')->call('logout');

        $component = Volt::test('pages.auth.login')
            ->set('form.email', $staff->email)
            ->set('form.password', 'password');
        $component->call('login');

        $component->assertHasErrors()->assertNoRedirect();
        $this->assertGuest();
    }

    public function test_reactivating_a_user_restores_their_login(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create(['active' => false]);

        $this->actingAs($manager)->post(route('users.reactivate', $staff))->assertRedirect();
        $this->assertTrue($staff->fresh()->active);

        // Same reasoning as the deactivate test above: without logging the
        // manager out first, assertAuthenticated() below would trivially
        // pass on the manager's leftover session even if the staff login
        // itself failed.
        Volt::test('layout.navigation')->call('logout');

        $component = Volt::test('pages.auth.login')
            ->set('form.email', $staff->email)
            ->set('form.password', 'password');
        $component->call('login');

        $component->assertHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
        $this->assertSame($staff->id, auth()->id());
    }

    public function test_branch_manager_cannot_deactivate_staff_from_another_branch(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $riversStaff = User::factory()->salesStaff($this->rivers)->create();

        $this->actingAs($manager)->post(route('users.deactivate', $riversStaff))->assertForbidden();
        $this->assertTrue($riversStaff->fresh()->active);
    }
}
