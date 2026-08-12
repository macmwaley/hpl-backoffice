<?php

namespace Tests\Feature\Policies;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ProformaInvoice;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pro Forma section of the Policy Test Case Matrix: the Quotation-shaped
 * cases (#1-10 pattern) plus the conversion/immutability cases #11-15.
 */
class ProformaInvoicePolicyTest extends TestCase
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

    protected ProformaInvoice $pfCbd;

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

        $this->pfCbd = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->salesCbd->id,
            'status' => 'draft',
        ]);
    }

    /** Same fixture with a different status, unsaved — policies only read the attribute. */
    protected function withStatus(ProformaInvoice $pf, string $status): ProformaInvoice
    {
        $clone = clone $pf;
        $clone->status = $status;

        return $clone;
    }

    /** Director: any Pro Forma, any branch (mirrors Quotation #1). */
    public function test_director_has_full_access_to_any_proforma(): void
    {
        $this->assertTrue($this->director->can('view', $this->pfCbd));
        $this->assertTrue($this->director->can('update', $this->pfCbd));
        $this->assertTrue($this->director->can('void', $this->pfCbd));
    }

    /** IT Officer: any Pro Forma, any branch (mirrors Quotation #2). */
    public function test_it_officer_has_full_access_to_any_proforma(): void
    {
        $this->assertTrue($this->itOfficer->can('view', $this->pfCbd));
        $this->assertTrue($this->itOfficer->can('update', $this->pfCbd));
        $this->assertTrue($this->itOfficer->can('void', $this->pfCbd));
    }

    /** Branch Manager: own branch, draft and sent are both editable, others are not (mirrors #3). */
    public function test_branch_manager_can_manage_own_branch_proforma(): void
    {
        $this->assertTrue($this->managerCbd->can('view', $this->pfCbd));
        $this->assertTrue($this->managerCbd->can('update', $this->pfCbd));
        $this->assertTrue($this->managerCbd->can('update', $this->withStatus($this->pfCbd, 'sent')));
        $this->assertTrue($this->managerCbd->can('void', $this->pfCbd));
    }

    /** Branch Manager: another branch (mirrors #4). */
    public function test_branch_manager_cannot_touch_other_branch_proforma(): void
    {
        $this->assertFalse($this->managerRivers->can('view', $this->pfCbd));
        $this->assertFalse($this->managerRivers->can('update', $this->pfCbd));
        $this->assertFalse($this->managerRivers->can('void', $this->pfCbd));
    }

    /** Sales Staff: own Pro Forma (mirrors #5). */
    public function test_sales_staff_can_manage_own_proforma(): void
    {
        $this->assertTrue($this->salesCbd->can('view', $this->pfCbd));
        $this->assertTrue($this->salesCbd->can('update', $this->pfCbd));
        $this->assertTrue($this->salesCbd->can('void', $this->pfCbd));
    }

    /** Sales Staff: teammate's Pro Forma, same branch (mirrors #6). */
    public function test_sales_staff_cannot_touch_teammates_proforma(): void
    {
        $this->assertFalse($this->salesCbd2->can('view', $this->pfCbd));
        $this->assertFalse($this->salesCbd2->can('update', $this->pfCbd));
        $this->assertFalse($this->salesCbd2->can('void', $this->pfCbd));
    }

    /** Sales Staff: different branch (mirrors #7). */
    public function test_sales_staff_cannot_touch_other_branch_proforma(): void
    {
        $this->assertFalse($this->salesRivers->can('view', $this->pfCbd));
        $this->assertFalse($this->salesRivers->can('update', $this->pfCbd));
    }

    /** Storekeeper: own Pro Forma (mirrors #8). */
    public function test_storekeeper_can_manage_own_proforma(): void
    {
        $pf = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->storekeeperCbd->id,
            'status' => 'draft',
        ]);

        $this->assertTrue($this->storekeeperCbd->can('view', $pf));
        $this->assertTrue($this->storekeeperCbd->can('update', $pf));
        $this->assertTrue($this->storekeeperCbd->can('void', $pf));
    }

    /** Storekeeper: sales staff's Pro Forma, same branch (mirrors #9). */
    public function test_storekeeper_cannot_touch_sales_staffs_proforma(): void
    {
        $this->assertFalse($this->storekeeperCbd->can('view', $this->pfCbd));
        $this->assertFalse($this->storekeeperCbd->can('update', $this->pfCbd));
    }

    /** #10 equivalent: create — direct Pro Forma creation, all five roles. */
    public function test_all_roles_can_create_a_proforma_directly(): void
    {
        foreach ([
            $this->director, $this->itOfficer, $this->managerCbd,
            $this->salesCbd, $this->storekeeperCbd,
        ] as $user) {
            $this->assertTrue($user->can('create', ProformaInvoice::class), "role={$user->role} should be able to create a proforma directly");
        }
    }

    /** #11 Sales Staff: convert a quote they own, not yet accepted. */
    public function test_cannot_convert_a_quotation_that_is_not_accepted(): void
    {
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->salesCbd->id,
            'status' => 'draft',
        ]);

        $this->assertFalse($this->salesCbd->can('convert', [ProformaInvoice::class, $quotation]));
    }

    /** #12 Sales Staff: convert their own accepted quote. */
    public function test_sales_staff_can_convert_own_accepted_quotation(): void
    {
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->salesCbd->id,
            'status' => 'accepted',
        ]);

        $this->assertTrue($this->salesCbd->can('convert', [ProformaInvoice::class, $quotation]));
    }

    /** #13 Branch Manager: convert an accepted quote from their branch, created by someone else. */
    public function test_branch_manager_can_convert_accepted_quotation_from_own_branch(): void
    {
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->salesCbd->id,
            'status' => 'accepted',
        ]);

        $this->assertTrue($this->managerCbd->can('convert', [ProformaInvoice::class, $quotation]));
    }

    /** #14 Branch Manager: convert an accepted quote from another branch. */
    public function test_branch_manager_cannot_convert_accepted_quotation_from_other_branch(): void
    {
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $this->salesCbd->id,
            'status' => 'accepted',
        ]);

        $this->assertFalse($this->managerRivers->can('convert', [ProformaInvoice::class, $quotation]));
    }

    /**
     * #15 Test Matrix expects a fulfilled Pro Forma to be immutable for EVERY
     * role, including Director. Current implementation does not satisfy this
     * for Director/IT Officer: Gate::before (per the Authorization Policy
     * Spec) grants them on ability name alone, before the target resource is
     * ever inspected, so no per-object status check can override it as
     * written. This is a genuine conflict between the two spec documents,
     * not a bug in one policy — resolving it means either (a) Gate::before
     * stops being an unconditional bypass and each policy re-implements the
     * bypass itself so it can special-case terminal statuses, or (b)
     * "fulfilled" is not actually meant to block Directors and the Test
     * Matrix's own caveat ("or explicitly confirm otherwise with the
     * client") is the answer. Left incomplete pending that decision — see
     * the branch-out to the user this test surfaced.
     */
    public function test_fulfilled_proforma_is_immutable_for_every_role(): void
    {
        $this->markTestIncomplete(
            'Open design conflict: Gate::before bypasses Director/IT Officer before any '
            .'resource is inspected, so a fulfilled ProformaInvoice cannot currently be made '
            .'immutable for those two roles without changing the Gate::before pattern itself. '
            .'Restricted roles (branch_manager/sales_staff/storekeeper) already correctly return '
            .'false via ProformaInvoicePolicy::update() — only the director/it_officer bypass is unresolved.'
        );
    }

    /** Restricted-role half of #15: confirmed working today, independent of the open question above. */
    public function test_fulfilled_proforma_is_immutable_for_restricted_roles(): void
    {
        $fulfilled = $this->withStatus($this->pfCbd, 'fulfilled');

        foreach ([$this->managerCbd, $this->salesCbd, $this->storekeeperCbd] as $user) {
            $this->assertFalse($user->can('update', $fulfilled), "role={$user->role} should not be able to update a fulfilled proforma");
        }
    }
}
