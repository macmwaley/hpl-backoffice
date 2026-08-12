<?php

namespace Tests\Feature\Http;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Policy Test Case Matrix, "Cross-cutting: query scoping" section, cases
 * #44-47 — deferred since M2 step 5 because no index() route existed yet
 * to test against. These test list FILTERING via a real HTTP request, not
 * a Gate::allows() call — QuotationController::index()'s match(), not
 * QuotationPolicy.
 */
class QuotationIndexTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Branch $rivers;

    protected Quotation $cbdBySalesA;

    protected Quotation $cbdBySalesB;

    protected Quotation $riversQuotation;

    protected User $salesA;

    protected User $salesB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->rivers = Branch::factory()->create(['code' => '2RV']);
        $client = Client::factory()->create();

        $this->salesA = User::factory()->salesStaff($this->cbd)->create();
        $this->salesB = User::factory()->salesStaff($this->cbd)->create();
        $riversStaff = User::factory()->salesStaff($this->rivers)->create();

        $this->cbdBySalesA = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $client->id, 'created_by' => $this->salesA->id,
        ]);
        $this->cbdBySalesB = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $client->id, 'created_by' => $this->salesB->id,
        ]);
        $this->riversQuotation = Quotation::factory()->create([
            'branch_id' => $this->rivers->id, 'client_id' => $client->id, 'created_by' => $riversStaff->id,
        ]);
    }

    /** #44: Branch Manager sees only own-branch records, regardless of total count across both branches. */
    public function test_branch_manager_sees_only_own_branch_quotations(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $response = $this->actingAs($manager)->get(route('quotations.index'));

        $response->assertOk();
        $response->assertSee($this->cbdBySalesA->doc_number);
        $response->assertSee($this->cbdBySalesB->doc_number);
        $response->assertDontSee($this->riversQuotation->doc_number);
    }

    /** #45: Sales Staff sees only own-created records, even ones from teammates at the same branch. */
    public function test_sales_staff_sees_only_their_own_quotations(): void
    {
        $response = $this->actingAs($this->salesA)->get(route('quotations.index'));

        $response->assertOk();
        $response->assertSee($this->cbdBySalesA->doc_number);
        $response->assertDontSee($this->cbdBySalesB->doc_number);
        $response->assertDontSee($this->riversQuotation->doc_number);
    }

    /** #46: Director sees records from both branches. */
    public function test_director_sees_quotations_from_both_branches(): void
    {
        $director = User::factory()->director()->create();

        $response = $this->actingAs($director)->get(route('quotations.index'));

        $response->assertOk();
        $response->assertSee($this->cbdBySalesA->doc_number);
        $response->assertSee($this->cbdBySalesB->doc_number);
        $response->assertSee($this->riversQuotation->doc_number);
    }

    /** #46, IT Officer half: same both-branch visibility as Director. */
    public function test_it_officer_sees_quotations_from_both_branches(): void
    {
        $itOfficer = User::factory()->itOfficer()->create();

        $response = $this->actingAs($itOfficer)->get(route('quotations.index'));

        $response->assertSee($this->cbdBySalesA->doc_number);
        $response->assertSee($this->riversQuotation->doc_number);
    }

    /**
     * #47: fetching a specific out-of-scope document by ID must be an
     * explicit denial (403), not a silent empty response — i.e. the
     * restriction has to be real authorization on show(), not just an
     * artifact of what index() happens to filter out of a list.
     */
    public function test_out_of_scope_document_is_an_explicit_403_not_a_silent_empty_response(): void
    {
        // Confirms the restriction: the document exists, is a genuine
        // record, and salesA is simply not allowed to see it — not that it
        // was never created or somehow doesn't exist.
        $this->assertDatabaseHas('quotations', ['id' => $this->riversQuotation->id]);

        $response = $this->actingAs($this->salesA)->get(route('quotations.show', $this->riversQuotation));

        $response->assertForbidden();
        $response->assertDontSee($this->riversQuotation->doc_number);
    }

    public function test_out_of_scope_document_is_forbidden_for_a_branch_manager_of_another_branch(): void
    {
        $riversManager = User::factory()->branchManager($this->rivers)->create();

        $this->actingAs($riversManager)
            ->get(route('quotations.show', $this->cbdBySalesA))
            ->assertForbidden();
    }

    public function test_storekeeper_only_sees_their_own_quotations(): void
    {
        $storekeeper = User::factory()->storekeeper($this->cbd)->create();
        $ownQuotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => Client::factory(),
            'created_by' => $storekeeper->id,
        ]);

        $response = $this->actingAs($storekeeper)->get(route('quotations.index'));

        $response->assertSee($ownQuotation->doc_number);
        $response->assertDontSee($this->cbdBySalesA->doc_number);
        $response->assertDontSee($this->riversQuotation->doc_number);
    }
}
