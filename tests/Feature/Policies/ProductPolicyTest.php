<?php

namespace Tests\Feature\Policies;

use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cases #22-27 of the Policy Test Case Matrix (Product / catalogue section).
 */
class ProductPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected User $director;

    protected User $itOfficer;

    protected User $managerCbd;

    protected User $managerRivers;

    protected User $salesCbd;

    protected User $storekeeperCbd;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $cbd = Branch::factory()->create(['code' => 'CBD']);
        $rivers = Branch::factory()->create(['code' => '2RV']);

        $this->director = User::factory()->director()->create();
        $this->itOfficer = User::factory()->itOfficer()->create();
        $this->managerCbd = User::factory()->branchManager($cbd)->create();
        $this->managerRivers = User::factory()->branchManager($rivers)->create();
        $this->salesCbd = User::factory()->salesStaff($cbd)->create();
        $this->storekeeperCbd = User::factory()->storekeeper($cbd)->create();

        // #25: created by CBD's manager, to be edited by Two Rivers' manager below.
        $this->product = Product::factory()->create(['created_by' => $this->managerCbd->id]);
    }

    /** #22 Director: any product. */
    public function test_director_has_full_access_to_any_product(): void
    {
        $this->assertTrue($this->director->can('view', $this->product));
        $this->assertTrue($this->director->can('create', Product::class));
        $this->assertTrue($this->director->can('update', $this->product));
        $this->assertTrue($this->director->can('delete', $this->product));
    }

    /** #23 IT Officer: any product. */
    public function test_it_officer_has_full_access_to_any_product(): void
    {
        $this->assertTrue($this->itOfficer->can('view', $this->product));
        $this->assertTrue($this->itOfficer->can('create', Product::class));
        $this->assertTrue($this->itOfficer->can('update', $this->product));
        $this->assertTrue($this->itOfficer->can('delete', $this->product));
    }

    /** #24 Branch Manager: any product — catalogue is central, not branch-scoped. */
    public function test_branch_manager_has_full_access_to_any_product(): void
    {
        $this->assertTrue($this->managerRivers->can('view', $this->product));
        $this->assertTrue($this->managerRivers->can('create', Product::class));
        $this->assertTrue($this->managerRivers->can('update', $this->product));
        $this->assertTrue($this->managerRivers->can('delete', $this->product));
    }

    /** #25 Two Rivers' manager editing a product CBD's manager created — confirms no origin restriction. */
    public function test_branch_manager_can_edit_product_created_by_a_different_branchs_manager(): void
    {
        $this->assertTrue($this->product->created_by === $this->managerCbd->id);
        $this->assertTrue($this->managerRivers->can('update', $this->product));
    }

    /** #26 Sales Staff: view only. */
    public function test_sales_staff_has_view_only_access_to_products(): void
    {
        $this->assertTrue($this->salesCbd->can('view', $this->product));
        $this->assertFalse($this->salesCbd->can('create', Product::class));
        $this->assertFalse($this->salesCbd->can('update', $this->product));
        $this->assertFalse($this->salesCbd->can('delete', $this->product));
    }

    /** #27 Storekeeper: view only. */
    public function test_storekeeper_has_view_only_access_to_products(): void
    {
        $this->assertTrue($this->storekeeperCbd->can('view', $this->product));
        $this->assertFalse($this->storekeeperCbd->can('create', Product::class));
        $this->assertFalse($this->storekeeperCbd->can('update', $this->product));
        $this->assertFalse($this->storekeeperCbd->can('delete', $this->product));
    }
}
