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
     * #15, resolved: a fulfilled Pro Forma is hard-blocked from `update` for
     * every restricted role, with no exception. Director/IT Officer keep the
     * `update` ability true via the unconditional Gate::before bypass — that
     * was a deliberate decision, not left unresolved: editing a terminal
     * document is still something only they can reach, but the *mechanism*
     * they must use is DocumentReopenService, not a plain ->update() call.
     * DocumentReopenService is what actually enforces the reason-required,
     * distinctly-audited ('reopened_fulfilled'/'reopened_voided') flow —
     * see DocumentReopenServiceTest for that enforcement.
     */
    public function test_fulfilled_proforma_update_ability_is_role_dependent(): void
    {
        $fulfilled = $this->withStatus($this->pfCbd, 'fulfilled');

        $this->assertTrue($this->director->can('update', $fulfilled));
        $this->assertTrue($this->itOfficer->can('update', $fulfilled));

        foreach ([$this->managerCbd, $this->salesCbd, $this->storekeeperCbd] as $user) {
            $this->assertFalse($user->can('update', $fulfilled), "role={$user->role} should not be able to update a fulfilled proforma");
        }
    }

    /**
     * void() must reject every terminal status for restricted roles — matching
     * QuotationPolicy::void() (added at the same time, same reasoning: nothing
     * previously stopped an already-fulfilled/expired/voided Pro Forma from
     * being "voided" again). Director/IT still show true here via Gate::before,
     * same as update() above — the void() ability itself isn't where that gets
     * closed; see the note on this method for why a future controller can't
     * rely on this check alone.
     */
    public function test_void_rejects_every_terminal_status_for_restricted_roles(): void
    {
        foreach (['expired', 'voided', 'fulfilled'] as $status) {
            $terminal = $this->withStatus($this->pfCbd, $status);

            foreach ([$this->managerCbd, $this->salesCbd, $this->storekeeperCbd] as $user) {
                $this->assertFalse($user->can('void', $terminal), "role={$user->role} should not be able to void a {$status} proforma");
            }
        }
    }

    public function test_void_still_works_for_non_terminal_statuses(): void
    {
        foreach (['draft', 'sent'] as $status) {
            $nonTerminal = $this->withStatus($this->pfCbd, $status);

            $this->assertTrue($this->salesCbd->can('void', $nonTerminal), "sales_staff should be able to void a {$status} proforma");
        }
    }
}
