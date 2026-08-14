<?php

namespace Tests\Feature\Livewire;

use App\Livewire\QuotationsIndex;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quotations Index round: search (§4) and filters (§5). The underlying
 * query-scoping rule itself (Policy Spec §2) is still covered end-to-end via
 * a real HTTP request in tests/Feature/Http/QuotationIndexTest.php — these
 * tests are specifically about search/filter narrowing composing correctly
 * ON TOP of that scoping, not re-testing the scoping rule from scratch.
 */
class QuotationsIndexTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Branch $rivers;

    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->rivers = Branch::factory()->create(['code' => '2RV']);
        $this->client = Client::factory()->create(['name' => 'Acme Traders']);
    }

    public function test_search_matches_on_document_number(): void
    {
        $user = User::factory()->director()->create();
        $match = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-QT-01-0826',
        ]);
        $other = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-QT-02-0826',
        ]);

        $response = Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->set('search', '01-0826');

        $response->assertSee($match->doc_number);
        $response->assertDontSee($other->doc_number);
    }

    public function test_search_matches_on_client_name(): void
    {
        $user = User::factory()->director()->create();
        $acme = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $otherClient = Client::factory()->create(['name' => 'Zeta Corp']);
        $zeta = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $otherClient->id]);

        $response = Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->set('search', 'Acme');

        $response->assertSee($acme->doc_number);
        $response->assertDontSee($zeta->doc_number);
    }

    public function test_search_respects_existing_scoping_for_sales_staff(): void
    {
        $salesA = User::factory()->salesStaff($this->cbd)->create();
        $salesB = User::factory()->salesStaff($this->cbd)->create();

        // Same client name matches both — search alone would surface
        // salesB's quotation too if scoping weren't still applied first.
        $own = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesA->id,
        ]);
        $colleagues = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesB->id,
        ]);

        $response = Livewire::actingAs($salesA)
            ->test(QuotationsIndex::class)
            ->set('search', 'Acme');

        $response->assertSee($own->doc_number);
        $response->assertDontSee($colleagues->doc_number);
    }

    public function test_status_filter_narrows_to_one_status(): void
    {
        $user = User::factory()->director()->create();
        $draft = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'draft']);
        $sent = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'sent']);

        $response = Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->set('statusFilter', 'sent');

        $response->assertSee($sent->doc_number);
        $response->assertDontSee($draft->doc_number);
    }

    public function test_search_and_status_filter_combine(): void
    {
        $user = User::factory()->director()->create();
        $matchesBoth = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'sent',
        ]);
        $matchesSearchOnly = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'draft',
        ]);
        $otherClient = Client::factory()->create(['name' => 'Zeta Corp']);
        $matchesStatusOnly = Quotation::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $otherClient->id, 'status' => 'sent',
        ]);

        $response = Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->set('search', 'Acme')
            ->set('statusFilter', 'sent');

        $response->assertSee($matchesBoth->doc_number);
        $response->assertDontSee($matchesSearchOnly->doc_number);
        $response->assertDontSee($matchesStatusOnly->doc_number);
    }

    public function test_branch_filter_narrows_to_one_branch_for_director(): void
    {
        $director = User::factory()->director()->create();
        $cbdQuotation = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $riversQuotation = Quotation::factory()->create(['branch_id' => $this->rivers->id, 'client_id' => $this->client->id]);

        $response = Livewire::actingAs($director)
            ->test(QuotationsIndex::class)
            ->set('branchFilter', $this->cbd->id);

        $response->assertSee($cbdQuotation->doc_number);
        $response->assertDontSee($riversQuotation->doc_number);
    }

    /**
     * §5: the branch filter <select> is only rendered for Director/IT
     * Officer in the view, but that alone is just hiding a form control —
     * QuotationsIndex::quotations() ignores $branchFilter for every other
     * role server-side too, so a crafted request can't use it to escape the
     * branch/creator scoping that already applies to those roles.
     */
    public function test_branch_filter_has_no_effect_for_a_branch_manager(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $ownBranchQuotation = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $riversQuotation = Quotation::factory()->create(['branch_id' => $this->rivers->id, 'client_id' => $this->client->id]);

        $response = Livewire::actingAs($manager)
            ->test(QuotationsIndex::class)
            ->set('branchFilter', $this->rivers->id);

        $response->assertSee($ownBranchQuotation->doc_number);
        $response->assertDontSee($riversQuotation->doc_number);
    }

    public function test_branch_filter_select_is_only_rendered_for_director_and_it_officer(): void
    {
        $director = User::factory()->director()->create();
        $manager = User::factory()->branchManager($this->cbd)->create();

        Livewire::actingAs($director)->test(QuotationsIndex::class)
            ->assertSeeHtml('wire:model.live="branchFilter"');

        Livewire::actingAs($manager)->test(QuotationsIndex::class)
            ->assertDontSeeHtml('wire:model.live="branchFilter"');
    }
}
