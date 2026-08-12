<?php

namespace Tests\Feature\Policies;

use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Delivery Note section of the Policy Test Case Matrix: the Quotation-shaped
 * cases (#1-10 pattern, ownership keyed on issued_by not created_by) plus
 * the explicitly numbered cases #16-21.
 */
class DeliveryNotePolicyTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Branch $rivers;

    protected User $director;

    protected User $managerCbd;

    protected User $managerRivers;

    protected User $salesCbd;

    protected User $storekeeperCbd;

    protected User $storekeeperCbd2;

    protected DeliveryNote $dnCbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->rivers = Branch::factory()->create(['code' => '2RV']);

        $this->director = User::factory()->director()->create();
        $this->managerCbd = User::factory()->branchManager($this->cbd)->create();
        $this->managerRivers = User::factory()->branchManager($this->rivers)->create();
        $this->salesCbd = User::factory()->salesStaff($this->cbd)->create();
        $this->storekeeperCbd = User::factory()->storekeeper($this->cbd)->create();
        $this->storekeeperCbd2 = User::factory()->storekeeper($this->cbd)->create();

        // issued by a storekeeper, as the typical case — sales-staff-issued
        // notes are covered explicitly in #18.
        $this->dnCbd = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'issued_by' => $this->storekeeperCbd->id,
            'status' => 'draft',
        ]);
    }

    /** Mirrors Quotation #1/#2: Director bypasses everything. */
    public function test_director_has_full_access_to_any_delivery_note(): void
    {
        $this->assertTrue($this->director->can('view', $this->dnCbd));
        $this->assertTrue($this->director->can('update', $this->dnCbd));
        $this->assertTrue($this->director->can('void', $this->dnCbd));
    }

    /** #19 Branch Manager: own branch, issued by a Storekeeper. */
    public function test_branch_manager_can_view_own_branch_delivery_note_issued_by_storekeeper(): void
    {
        $this->assertTrue($this->managerCbd->can('view', $this->dnCbd));
        $this->assertTrue($this->managerCbd->can('update', $this->dnCbd));
        $this->assertTrue($this->managerCbd->can('void', $this->dnCbd));
    }

    /** #20 Branch Manager: other branch. */
    public function test_branch_manager_cannot_view_other_branch_delivery_note(): void
    {
        $this->assertFalse($this->managerRivers->can('view', $this->dnCbd));
        $this->assertFalse($this->managerRivers->can('update', $this->dnCbd));
        $this->assertFalse($this->managerRivers->can('void', $this->dnCbd));
    }

    /** #17 Storekeeper: own Delivery Note. */
    public function test_storekeeper_can_manage_own_delivery_note(): void
    {
        $this->assertTrue($this->storekeeperCbd->can('view', $this->dnCbd));
        $this->assertTrue($this->storekeeperCbd->can('update', $this->dnCbd));
        $this->assertTrue($this->storekeeperCbd->can('void', $this->dnCbd));
    }

    /** Mirrors Quotation #9: a colleague's Delivery Note, same branch, is off-limits. */
    public function test_storekeeper_cannot_touch_colleagues_delivery_note(): void
    {
        $this->assertFalse($this->storekeeperCbd2->can('view', $this->dnCbd));
        $this->assertFalse($this->storekeeperCbd2->can('update', $this->dnCbd));
        $this->assertFalse($this->storekeeperCbd2->can('void', $this->dnCbd));
    }

    /** #16 + #18: Storekeeper AND Sales Staff both get create rights — identical to each other. */
    public function test_storekeeper_and_sales_staff_have_identical_create_rights(): void
    {
        $this->assertTrue($this->storekeeperCbd->can('create', DeliveryNote::class));
        $this->assertTrue($this->salesCbd->can('create', DeliveryNote::class));
        $this->assertTrue($this->managerCbd->can('create', DeliveryNote::class));
        $this->assertTrue($this->director->can('create', DeliveryNote::class));
    }

    /**
     * #18 Sales Staff: a note they issue themselves is theirs to view/manage,
     * same rule as Storekeeper (issued_by, not created_by, is the ownership key).
     */
    public function test_sales_staff_can_manage_delivery_note_they_issued(): void
    {
        $note = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'issued_by' => $this->salesCbd->id,
            'status' => 'draft',
        ]);

        $this->assertTrue($this->salesCbd->can('view', $note));
        $this->assertTrue($this->salesCbd->can('update', $note));
        $this->assertTrue($this->salesCbd->can('void', $note));
    }

    /** #21 Delivery Note without a linked Pro Forma — the link is optional, not required. */
    public function test_can_create_delivery_note_without_a_linked_proforma(): void
    {
        $note = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'issued_by' => $this->storekeeperCbd->id,
            'proforma_invoice_id' => null,
        ]);

        $this->assertNull($note->proforma_invoice_id);
        $this->assertNotNull($note->id);
    }

    /** Same fixture with a different status, unsaved — policies only read the attribute. */
    protected function withStatus(DeliveryNote $note, string $status): DeliveryNote
    {
        $clone = clone $note;
        $clone->status = $status;

        return $clone;
    }

    /**
     * void() must reject the terminal status for restricted roles — matching
     * QuotationPolicy::void() (added at the same time, same reasoning:
     * nothing previously stopped an already-voided delivery note from being
     * "voided" again). Director still shows true here via Gate::before —
     * see the note on this method for why a future controller can't rely
     * on this check alone.
     */
    public function test_void_rejects_an_already_voided_note_for_restricted_roles(): void
    {
        $voided = $this->withStatus($this->dnCbd, 'voided');

        $this->assertFalse($this->managerCbd->can('void', $voided));
        $this->assertFalse($this->storekeeperCbd->can('void', $voided));
    }

    public function test_void_still_works_for_non_terminal_statuses(): void
    {
        foreach (['draft', 'issued'] as $status) {
            $nonTerminal = $this->withStatus($this->dnCbd, $status);

            $this->assertTrue($this->managerCbd->can('void', $nonTerminal), "branch_manager should be able to void a {$status} delivery note");
        }
    }
}
