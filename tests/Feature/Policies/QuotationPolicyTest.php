<?php

namespace Tests\Feature\Policies;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cases #1-10 of the Policy Test Case Matrix (Quotation section).
 */
class QuotationPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Branch $rivers;

    protected User $director;

    protected User $itOfficer;

    protected User $managerCbd;

    protected User $managerRivers;

    protected User $salesCbd;

    protected User $salesCbd2;

    protected User $salesRivers;

    protected User $storekeeperCbd;

    protected Quotation $quoteCbd;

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
        $this->salesCbd2 = User::factory()->salesStaff($this->cbd)->create();
        $this->salesRivers = User::factory()->salesStaff($this->rivers)->create();
        $this->storekeeperCbd = User::factory()->storekeeper($this->cbd)->create();

        $this->quoteCbd = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->salesCbd->id,
            'status' => 'draft',
        ]);
    }

    /** Same fixture, but status flipped to 'sent' without persisting — policies only read the attribute. */
    protected function sent(Quotation $quotation): Quotation
    {
        $clone = clone $quotation;
        $clone->status = 'sent';

        return $clone;
    }

    /** #1 Director: any quotation, any branch. */
    public function test_director_has_full_access_to_any_quotation(): void
    {
        $this->assertTrue($this->director->can('view', $this->quoteCbd));
        $this->assertTrue($this->director->can('update', $this->quoteCbd));
        $this->assertTrue($this->director->can('update', $this->sent($this->quoteCbd)));
        $this->assertTrue($this->director->can('void', $this->quoteCbd));
    }

    /** #2 IT Officer: any quotation, any branch. */
    public function test_it_officer_has_full_access_to_any_quotation(): void
    {
        $this->assertTrue($this->itOfficer->can('view', $this->quoteCbd));
        $this->assertTrue($this->itOfficer->can('update', $this->quoteCbd));
        $this->assertTrue($this->itOfficer->can('update', $this->sent($this->quoteCbd)));
        $this->assertTrue($this->itOfficer->can('void', $this->quoteCbd));
    }

    /** #3 Branch Manager: quotation from own branch. */
    public function test_branch_manager_can_manage_own_branch_quotation(): void
    {
        $this->assertTrue($this->managerCbd->can('view', $this->quoteCbd));
        $this->assertTrue($this->managerCbd->can('update', $this->quoteCbd));
        $this->assertFalse($this->managerCbd->can('update', $this->sent($this->quoteCbd)));
        $this->assertTrue($this->managerCbd->can('void', $this->quoteCbd));
    }

    /** #4 Branch Manager: quotation from another branch. */
    public function test_branch_manager_cannot_touch_other_branch_quotation(): void
    {
        $this->assertFalse($this->managerRivers->can('view', $this->quoteCbd));
        $this->assertFalse($this->managerRivers->can('update', $this->quoteCbd));
        $this->assertFalse($this->managerRivers->can('update', $this->sent($this->quoteCbd)));
        $this->assertFalse($this->managerRivers->can('void', $this->quoteCbd));
    }

    /** #5 Sales Staff: own quotation. */
    public function test_sales_staff_can_manage_own_quotation(): void
    {
        $this->assertTrue($this->salesCbd->can('view', $this->quoteCbd));
        $this->assertTrue($this->salesCbd->can('update', $this->quoteCbd));
        $this->assertFalse($this->salesCbd->can('update', $this->sent($this->quoteCbd)));
        $this->assertTrue($this->salesCbd->can('void', $this->quoteCbd));
    }

    /** #6 Sales Staff: quotation created by another sales staff, same branch. */
    public function test_sales_staff_cannot_touch_teammates_quotation(): void
    {
        $this->assertFalse($this->salesCbd2->can('view', $this->quoteCbd));
        $this->assertFalse($this->salesCbd2->can('update', $this->quoteCbd));
        $this->assertFalse($this->salesCbd2->can('void', $this->quoteCbd));
    }

    /** #7 Sales Staff: quotation from a different branch. */
    public function test_sales_staff_cannot_touch_other_branch_quotation(): void
    {
        $this->assertFalse($this->salesRivers->can('view', $this->quoteCbd));
        $this->assertFalse($this->salesRivers->can('update', $this->quoteCbd));
        $this->assertFalse($this->salesRivers->can('void', $this->quoteCbd));
    }

    /** #8 Storekeeper: own quotation. */
    public function test_storekeeper_can_manage_own_quotation(): void
    {
        $quote = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->storekeeperCbd->id,
            'status' => 'draft',
        ]);

        $this->assertTrue($this->storekeeperCbd->can('view', $quote));
        $this->assertTrue($this->storekeeperCbd->can('update', $quote));
        $this->assertFalse($this->storekeeperCbd->can('update', $this->sent($quote)));
        $this->assertTrue($this->storekeeperCbd->can('void', $quote));
    }

    /** #9 Storekeeper: quotation created by sales staff, same branch. */
    public function test_storekeeper_cannot_touch_sales_staffs_quotation(): void
    {
        $this->assertFalse($this->storekeeperCbd->can('view', $this->quoteCbd));
        $this->assertFalse($this->storekeeperCbd->can('update', $this->quoteCbd));
        $this->assertFalse($this->storekeeperCbd->can('void', $this->quoteCbd));
    }

    /** #10 create — all five roles. */
    public function test_all_roles_can_create_a_quotation(): void
    {
        foreach ([
            $this->director, $this->itOfficer, $this->managerCbd,
            $this->salesCbd, $this->storekeeperCbd,
        ] as $user) {
            $this->assertTrue($user->can('create', Quotation::class), "role={$user->role} should be able to create a quotation");
        }
    }
}
