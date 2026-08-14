<?php

namespace Tests\Feature\Livewire;

use App\Livewire\DeliveryNotesIndex;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mirrors QuotationsIndexTest/ProformaInvoicesIndexTest exactly, adapted
 * for DeliveryNote's ownership key (issued_by, not created_by).
 */
class DeliveryNotesIndexTest extends TestCase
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
        $match = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-DN-01-0826',
        ]);
        $other = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-DN-02-0826',
        ]);

        $response = Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->set('search', '01-0826');

        $response->assertSee($match->doc_number);
        $response->assertDontSee($other->doc_number);
    }

    public function test_search_matches_on_client_name(): void
    {
        $user = User::factory()->director()->create();
        $acme = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $otherClient = Client::factory()->create(['name' => 'Zeta Corp']);
        $zeta = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $otherClient->id]);

        $response = Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->set('search', 'Acme');

        $response->assertSee($acme->doc_number);
        $response->assertDontSee($zeta->doc_number);
    }

    public function test_search_respects_existing_scoping_for_storekeeper(): void
    {
        $storeA = User::factory()->storekeeper($this->cbd)->create();
        $storeB = User::factory()->storekeeper($this->cbd)->create();

        $own = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'issued_by' => $storeA->id,
        ]);
        $colleagues = DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'issued_by' => $storeB->id,
        ]);

        $response = Livewire::actingAs($storeA)
            ->test(DeliveryNotesIndex::class)
            ->set('search', 'Acme');

        $response->assertSee($own->doc_number);
        $response->assertDontSee($colleagues->doc_number);
    }

    public function test_status_filter_narrows_to_one_status(): void
    {
        $user = User::factory()->director()->create();
        $draft = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'draft']);
        $issued = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'status' => 'issued']);

        $response = Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->set('statusFilter', 'issued');

        $response->assertSee($issued->doc_number);
        $response->assertDontSee($draft->doc_number);
    }

    public function test_branch_filter_narrows_to_one_branch_for_director(): void
    {
        $director = User::factory()->director()->create();
        $cbdNote = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $riversNote = DeliveryNote::factory()->create(['branch_id' => $this->rivers->id, 'client_id' => $this->client->id]);

        $response = Livewire::actingAs($director)
            ->test(DeliveryNotesIndex::class)
            ->set('branchFilter', $this->cbd->id);

        $response->assertSee($cbdNote->doc_number);
        $response->assertDontSee($riversNote->doc_number);
    }

    public function test_branch_filter_has_no_effect_for_a_branch_manager(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $ownBranchNote = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id]);
        $riversNote = DeliveryNote::factory()->create(['branch_id' => $this->rivers->id, 'client_id' => $this->client->id]);

        $response = Livewire::actingAs($manager)
            ->test(DeliveryNotesIndex::class)
            ->set('branchFilter', $this->rivers->id);

        $response->assertSee($ownBranchNote->doc_number);
        $response->assertDontSee($riversNote->doc_number);
    }

    public function test_branch_filter_select_is_only_rendered_for_director_and_it_officer(): void
    {
        $director = User::factory()->director()->create();
        $manager = User::factory()->branchManager($this->cbd)->create();

        Livewire::actingAs($director)->test(DeliveryNotesIndex::class)
            ->assertSeeHtml('wire:model.live="branchFilter"');

        Livewire::actingAs($manager)->test(DeliveryNotesIndex::class)
            ->assertDontSeeHtml('wire:model.live="branchFilter"');
    }

    // --- Sorting (App\Livewire\Concerns\Sortable) — mirrors QuotationsIndexTest ---

    public function test_default_sort_is_newest_issue_date_first(): void
    {
        $user = User::factory()->director()->create();
        $older = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'issue_date' => '2026-01-01']);
        $newer = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'issue_date' => '2026-06-01']);

        Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->assertSeeInOrder([$newer->doc_number, $older->doc_number]);
    }

    public function test_clicking_the_same_field_again_toggles_direction(): void
    {
        $user = User::factory()->director()->create();
        $older = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'issue_date' => '2026-01-01']);
        $newer = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'issue_date' => '2026-06-01']);

        Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->call('sortBy', 'issue_date')
            ->assertSeeInOrder([$older->doc_number, $newer->doc_number]);
    }

    /** The join path — client_id doesn't reflect alphabetical client-name order. */
    public function test_sort_by_client_name_joins_correctly(): void
    {
        $user = User::factory()->director()->create();
        $acme = Client::factory()->create(['name' => 'Acme Traders']);
        $zeta = Client::factory()->create(['name' => 'Zeta Corp']);
        $acmeNote = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $acme->id]);
        $zetaNote = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $zeta->id]);

        Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->call('sortBy', 'client')
            ->assertSeeInOrder([$acmeNote->doc_number, $zetaNote->doc_number]);
    }

    public function test_sort_by_option_sets_field_and_direction_from_the_mobile_dropdown(): void
    {
        $user = User::factory()->director()->create();
        $a = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-DN-01-0826']);
        $b = DeliveryNote::factory()->create(['branch_id' => $this->cbd->id, 'client_id' => $this->client->id, 'doc_number' => 'HWP-CBD-DN-02-0826']);

        Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->call('sortByOption', 'doc_number:desc')
            ->assertSeeInOrder([$b->doc_number, $a->doc_number]);
    }

    /** Same regression pin as QuotationsIndexTest — asserts the rendered markup, not just the method logic. */
    public function test_mobile_sort_dropdown_actually_renders(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(DeliveryNotesIndex::class)
            ->assertDontSee('<x-sort-select', false)
            ->assertSeeHtml('aria-label="Sort by"')
            ->assertSeeHtml('wire:change="sortByOption($event.target.value)"');
    }
}
