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
}
