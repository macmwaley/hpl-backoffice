<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ProformaInvoicesIndex;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ProformaInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mirrors QuotationsIndexTest exactly — same search/filter/scoping-
 * composition cases, against ProformaInvoicesIndex instead of
 * QuotationsIndex. The end-to-end query-scoping rule itself is covered via
 * a real HTTP request in ProformaInvoiceControllerTest; these are
 * specifically about search/filter narrowing composing correctly on top.
 */
class ProformaInvoicesIndexTest extends TestCase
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
        $match = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-PF-01-0826',
        ]);
        $other = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-PF-02-0826',
        ]);

        $response = Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->set('search', '01-0826');

        $response->assertSee($match->doc_number);
        $response->assertDontSee($other->doc_number);
    }

    public function test_search_matches_on_client_name(): void
    {
        $user = User::factory()->director()->create();
        $acme = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $otherClient = Client::factory()->create(['name' => 'Zeta Corp']);
        $zeta = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $otherClient->id]);

        $response = Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->set('search', 'Acme');

        $response->assertSee($acme->doc_number);
        $response->assertDontSee($zeta->doc_number);
    }

    public function test_search_respects_existing_scoping_for_sales_staff(): void
    {
        $salesA = User::factory()->salesStaff($this->cbd)->create();
        $salesB = User::factory()->salesStaff($this->cbd)->create();

        $own = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesA->id,
        ]);
        $colleagues = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'created_by' => $salesB->id,
        ]);

        $response = Livewire::actingAs($salesA)
            ->test(ProformaInvoicesIndex::class)
            ->set('search', 'Acme');

        $response->assertSee($own->doc_number);
        $response->assertDontSee($colleagues->doc_number);
    }

    public function test_status_filter_narrows_to_one_status(): void
    {
        $user = User::factory()->director()->create();
        $draft = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'draft']);
        $sent = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'sent']);

        $response = Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->set('statusFilter', 'sent');

        $response->assertSee($sent->doc_number);
        $response->assertDontSee($draft->doc_number);
    }

    public function test_search_and_status_filter_combine(): void
    {
        $user = User::factory()->director()->create();
        $matchesBoth = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'sent',
        ]);
        $matchesSearchOnly = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'draft',
        ]);
        $otherClient = Client::factory()->create(['name' => 'Zeta Corp']);
        $matchesStatusOnly = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $otherClient->id, 'status' => 'sent',
        ]);

        $response = Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->set('search', 'Acme')
            ->set('statusFilter', 'sent');

        $response->assertSee($matchesBoth->doc_number);
        $response->assertDontSee($matchesSearchOnly->doc_number);
        $response->assertDontSee($matchesStatusOnly->doc_number);
    }

    public function test_branch_filter_narrows_to_one_branch_for_director(): void
    {
        $director = User::factory()->director()->create();
        $cbdInvoice = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $riversInvoice = ProformaInvoice::factory()->create(['branch_id' => $this->rivers->id, 'client_id' => $this->client->id]);

        $response = Livewire::actingAs($director)
            ->test(ProformaInvoicesIndex::class)
            ->set('branchFilter', $this->cbd->id);

        $response->assertSee($cbdInvoice->doc_number);
        $response->assertDontSee($riversInvoice->doc_number);
    }

    public function test_branch_filter_has_no_effect_for_a_branch_manager(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $ownBranchInvoice = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $riversInvoice = ProformaInvoice::factory()->create(['branch_id' => $this->rivers->id, 'client_id' => $this->client->id]);

        $response = Livewire::actingAs($manager)
            ->test(ProformaInvoicesIndex::class)
            ->set('branchFilter', $this->rivers->id);

        $response->assertSee($ownBranchInvoice->doc_number);
        $response->assertDontSee($riversInvoice->doc_number);
    }

    public function test_branch_filter_select_is_only_rendered_for_director_and_it_officer(): void
    {
        $director = User::factory()->director()->create();
        $manager = User::factory()->branchManager($this->cbd)->create();

        Livewire::actingAs($director)->test(ProformaInvoicesIndex::class)
            ->assertSeeHtml('wire:model.live="branchFilter"');

        Livewire::actingAs($manager)->test(ProformaInvoicesIndex::class)
            ->assertDontSeeHtml('wire:model.live="branchFilter"');
    }

    // --- Sorting (App\Livewire\Concerns\Sortable) — mirrors QuotationsIndexTest ---

    public function test_default_sort_is_newest_invoice_date_first(): void
    {
        $user = User::factory()->director()->create();
        $older = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'invoice_date' => '2026-01-01']);
        $newer = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'invoice_date' => '2026-06-01']);

        Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->assertSeeInOrder([$newer->doc_number, $older->doc_number]);
    }

    public function test_clicking_the_same_field_again_toggles_direction(): void
    {
        $user = User::factory()->director()->create();
        $older = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'invoice_date' => '2026-01-01']);
        $newer = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'invoice_date' => '2026-06-01']);

        Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->call('sortBy', 'invoice_date')
            ->assertSeeInOrder([$older->doc_number, $newer->doc_number]);
    }

    /** The join path — client_id doesn't reflect alphabetical client-name order. */
    public function test_sort_by_client_name_joins_correctly(): void
    {
        $user = User::factory()->director()->create();
        $acme = Client::factory()->create(['name' => 'Acme Traders']);
        $zeta = Client::factory()->create(['name' => 'Zeta Corp']);
        $acmeInvoice = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $acme->id]);
        $zetaInvoice = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $zeta->id]);

        Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->call('sortBy', 'client')
            ->assertSeeInOrder([$acmeInvoice->doc_number, $zetaInvoice->doc_number]);
    }

    public function test_sort_by_option_sets_field_and_direction_from_the_mobile_dropdown(): void
    {
        $user = User::factory()->director()->create();
        $a = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-PF-01-0826']);
        $b = ProformaInvoice::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-PF-02-0826']);

        Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->call('sortByOption', 'doc_number:desc')
            ->assertSeeInOrder([$b->doc_number, $a->doc_number]);
    }

    /** Same regression pin as QuotationsIndexTest — asserts the rendered markup, not just the method logic. */
    public function test_mobile_sort_dropdown_actually_renders(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(ProformaInvoicesIndex::class)
            ->assertDontSee('<x-sort-select', false)
            ->assertSeeHtml('aria-label="Sort by"')
            ->assertSeeHtml('wire:change="sortByOption($event.target.value)"');
    }
}
