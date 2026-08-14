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

    // --- Sorting (App\Livewire\Concerns\Sortable), shared by all three document indexes ---

    public function test_default_sort_is_newest_quote_date_first(): void
    {
        $user = User::factory()->director()->create();
        $older = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'quote_date' => '2026-01-01']);
        $newer = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'quote_date' => '2026-06-01']);

        Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->assertSeeInOrder([$newer->doc_number, $older->doc_number]);
    }

    public function test_clicking_the_same_field_again_toggles_direction(): void
    {
        $user = User::factory()->director()->create();
        $older = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'quote_date' => '2026-01-01']);
        $newer = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'quote_date' => '2026-06-01']);

        $component = Livewire::actingAs($user)->test(QuotationsIndex::class);

        // Same field as the default sort (quote_date) — first click flips
        // to ascending (oldest first), the opposite of the desc default.
        $component->call('sortBy', 'quote_date')
            ->assertSeeInOrder([$older->doc_number, $newer->doc_number]);

        // Clicking it again flips back.
        $component->call('sortBy', 'quote_date')
            ->assertSeeInOrder([$newer->doc_number, $older->doc_number]);
    }

    public function test_sort_by_doc_number_ascending(): void
    {
        $user = User::factory()->director()->create();
        $a = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-QT-01-0826']);
        $b = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-QT-02-0826']);

        Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->call('sortBy', 'doc_number')
            ->assertSeeInOrder([$a->doc_number, $b->doc_number]);
    }

    /**
     * The one sort field that isn't a native column on the quotations
     * table — client_id doesn't reflect alphabetical client-name order, so
     * this exercises applySort()'s join path specifically.
     */
    public function test_sort_by_client_name_joins_correctly(): void
    {
        $user = User::factory()->director()->create();
        $acme = Client::factory()->create(['name' => 'Acme Traders']);
        $zeta = Client::factory()->create(['name' => 'Zeta Corp']);
        $acmeQuotation = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $acme->id]);
        $zetaQuotation = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $zeta->id]);

        Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->call('sortBy', 'client')
            ->assertSeeInOrder([$acmeQuotation->doc_number, $zetaQuotation->doc_number]);
    }

    public function test_sort_by_option_sets_field_and_direction_from_the_mobile_dropdown(): void
    {
        $user = User::factory()->director()->create();
        $a = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-QT-01-0826']);
        $b = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-QT-02-0826']);

        Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->call('sortByOption', 'doc_number:desc')
            ->assertSeeInOrder([$b->doc_number, $a->doc_number]);
    }

    /** Sorting must compose with the existing scoping/search/filter chain, not replace or bypass it. */
    public function test_sorting_composes_with_the_status_filter_and_existing_scoping(): void
    {
        $salesA = User::factory()->salesStaff($this->cbd)->create();
        $salesB = User::factory()->salesStaff($this->cbd)->create();

        $ownDraft = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesA->id, 'status' => 'draft', 'doc_number' => 'HWP-CBD-QT-01-0826']);
        $ownSent = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesA->id, 'status' => 'sent', 'doc_number' => 'HWP-CBD-QT-02-0826']);
        $colleagueDraft = Quotation::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesB->id, 'status' => 'draft', 'doc_number' => 'HWP-CBD-QT-03-0826']);

        $response = Livewire::actingAs($salesA)
            ->test(QuotationsIndex::class)
            ->set('statusFilter', 'draft')
            ->call('sortBy', 'doc_number');

        // Status filter still narrows to draft, scoping still excludes the
        // colleague's quotation, and the surviving row is sorted correctly.
        $response->assertSee($ownDraft->doc_number);
        $response->assertDontSee($ownSent->doc_number);
        $response->assertDontSee($colleagueDraft->doc_number);
    }

    /**
     * Asserts the actual rendered markup, not just that sortByOption()
     * works when called directly on the component — a real regression
     * (nested-quote escaping in the Blade attribute confused the component
     * tag parser) left <x-sort-select> uncompiled, emitting the literal
     * tag as text with no working control at all, while every method-level
     * test above still passed since none of them touch the view. Caught
     * only via a live-rendered visual check, not this suite — this pins it.
     */
    public function test_mobile_sort_dropdown_actually_renders(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(QuotationsIndex::class)
            ->assertDontSee('<x-sort-select', false)
            ->assertSeeHtml('aria-label="Sort by"')
            ->assertSeeHtml('wire:change="sortByOption($event.target.value)"');
    }
}
