<?php

namespace Tests\Feature\Livewire;

use App\Livewire\DeliveryNoteForm;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\Product;
use App\Models\ProformaInvoice;
use App\Models\ProformaLineItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DeliveryNotePolicy::create() allows branch_manager/sales_staff/
 * storekeeper directly, plus director/it_officer via Gate::before — every
 * real role can create a Delivery Note, so unlike QuotationFormTest there's
 * no "cannot create" case to cover here; the matrix worth testing is
 * Storekeeper and Sales Staff having identical rights (per the confirmed
 * scope decision) and branch-scoping behaving the same as QuotationForm's.
 */
class DeliveryNoteFormTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->client = Client::factory()->create(['name' => 'Acme Hardware Ltd']);
    }

    public function test_storekeeper_creates_against_their_own_branch_with_no_branch_selector(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->assertDontSee('Select branch')
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Samsung 55" TV')
            ->set('lineItems.0.quantity_issued', 2)
            ->call('save');

        $note = DeliveryNote::query()->sole();
        $this->assertSame($this->cbd->id, $note->branch_id);
        $this->assertSame('draft', $note->status);
        $this->assertSame($user->id, $note->issued_by);
        $this->assertStringStartsWith('HWP-CBD-DN-', $note->doc_number);

        $line = $note->lineItems->sole();
        $this->assertSame('Samsung 55" TV', $line->description);
        $this->assertSame(2, $line->quantity_issued);
    }

    /** #16/#18 from the Policy Test Case Matrix: identical create rights to Storekeeper. */
    public function test_sales_staff_has_identical_create_rights_to_storekeeper(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('save');

        $note = DeliveryNote::query()->sole();
        $this->assertSame($user->id, $note->issued_by);
    }

    public function test_director_must_select_a_branch_to_create_a_delivery_note(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('save')
            ->assertHasErrors(['branchId' => 'required']);

        $this->assertSame(0, DeliveryNote::query()->count());
    }

    public function test_director_can_create_after_selecting_a_branch(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('branchId', $this->cbd->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('save');

        $this->assertSame($this->cbd->id, DeliveryNote::query()->sole()->branch_id);
    }

    public function test_product_selection_populates_the_description(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $product = Product::factory()->create(['name' => 'Samsung 55" 4K TV', 'is_service' => false, 'active' => true]);

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->call('selectProduct', 0, $product->id)
            ->set('lineItems.0.quantity_issued', 3)
            ->call('save');

        $line = DeliveryNote::query()->sole()->lineItems->sole();
        $this->assertSame($product->id, $line->product_id);
        $this->assertSame('Samsung 55" 4K TV', $line->description);
        $this->assertSame(3, $line->quantity_issued);
    }

    /** #21: the source Pro Forma link is genuinely optional. */
    public function test_delivery_note_can_be_created_without_a_linked_proforma(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('save');

        $this->assertNull(DeliveryNote::query()->sole()->proforma_invoice_id);
    }

    public function test_delivery_note_can_be_linked_to_a_source_proforma(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $proforma = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'doc_number' => 'HWP-CBD-PF-01-0826',
        ]);

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->call('selectProforma', $proforma->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('save');

        $this->assertSame($proforma->id, DeliveryNote::query()->sole()->proforma_invoice_id);
    }

    public function test_received_by_name_is_saved_when_provided(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('receivedByName', 'Jane Doe')
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('save');

        $this->assertSame('Jane Doe', DeliveryNote::query()->sole()->received_by_name);
    }

    public function test_multiple_line_items_are_saved(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Item one')
            ->set('lineItems.0.quantity_issued', 1)
            ->call('addLineItem')
            ->set('lineItems.1.description', 'Item two')
            ->set('lineItems.1.quantity_issued', 5)
            ->call('save');

        $this->assertSame(2, DeliveryNote::query()->sole()->lineItems()->count());
    }

    public function test_requires_at_least_one_line_item_with_a_description(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', '')
            ->call('save')
            ->assertHasErrors(['lineItems.0.description' => 'required']);

        $this->assertSame(0, DeliveryNote::query()->count());
    }

    // --- Prefill from a Fulfilled Pro Forma (client-side of the "Create Delivery Note" button) ---

    public function test_prefilling_from_a_proforma_copies_client_branch_link_and_line_items(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $proforma = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'status' => 'fulfilled',
        ]);
        $product = Product::factory()->create(['name' => 'Samsung 55" TV']);
        ProformaLineItem::factory()->create([
            'proforma_invoice_id' => $proforma->id,
            'product_id' => $product->id,
            'description' => 'Samsung 55" TV',
            'quantity' => 4,
        ]);
        ProformaLineItem::factory()->create([
            'proforma_invoice_id' => $proforma->id,
            'product_id' => null,
            'description' => 'Custom mount bracket',
            'quantity' => 1,
        ]);

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class, ['prefillFrom' => $proforma])
            ->assertSet('clientId', $this->client->id)
            ->assertSet('clientName', $this->client->name)
            ->assertSet('branchId', $this->cbd->id)
            ->assertSet('proformaInvoiceId', $proforma->id)
            ->assertSet('lineItems.0.product_id', $product->id)
            ->assertSet('lineItems.0.description', 'Samsung 55" TV')
            ->assertSet('lineItems.0.quantity_issued', 4)
            ->assertSet('lineItems.1.product_id', null)
            ->assertSet('lineItems.1.description', 'Custom mount bracket')
            ->assertSet('lineItems.1.quantity_issued', 1)
            ->call('save');

        $note = DeliveryNote::query()->sole();
        $this->assertSame($proforma->id, $note->proforma_invoice_id);
        $this->assertSame($this->cbd->id, $note->branch_id);
        $this->assertSame($this->client->id, $note->client_id);
        $this->assertSame(2, $note->lineItems()->count());
    }

    /**
     * The whole point of "prefill, not conversion": creating a Delivery
     * Note this way must not touch the Pro Forma's status or otherwise
     * prevent a second one — partial/repeat deliveries against the same
     * Pro Forma are legitimate.
     */
    public function test_prefilling_does_not_change_the_source_proformas_status(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $proforma = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'status' => 'fulfilled',
        ]);
        ProformaLineItem::factory()->create(['proforma_invoice_id' => $proforma->id]);

        Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class, ['prefillFrom' => $proforma])
            ->call('save');

        $this->assertSame('fulfilled', $proforma->fresh()->status);
    }

    public function test_a_second_delivery_note_can_be_created_from_the_same_fulfilled_proforma(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $proforma = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'status' => 'fulfilled',
        ]);
        ProformaLineItem::factory()->create(['proforma_invoice_id' => $proforma->id]);

        Livewire::actingAs($user)->test(DeliveryNoteForm::class, ['prefillFrom' => $proforma])->call('save');
        Livewire::actingAs($user)->test(DeliveryNoteForm::class, ['prefillFrom' => $proforma])->call('save');

        $this->assertSame(2, DeliveryNote::query()->where('proforma_invoice_id', $proforma->id)->count());
        $this->assertSame('fulfilled', $proforma->fresh()->status);
    }

    public function test_line_items_without_a_prefill_still_default_to_one_blank_row(): void
    {
        Livewire::actingAs(User::factory()->storekeeper($this->cbd)->create())
            ->test(DeliveryNoteForm::class)
            ->assertSet('lineItems.0.description', '');
    }

    /** Same confirmed-not-assumed check as QuotationFormTest, against this form's own product search. */
    public function test_product_search_excludes_inactive_products(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $active = Product::factory()->create(['name' => 'Active Widget', 'active' => true, 'is_service' => false]);
        $inactive = Product::factory()->create(['name' => 'Discontinued Widget', 'active' => false, 'is_service' => false]);

        $response = Livewire::actingAs($user)
            ->test(DeliveryNoteForm::class)
            ->set('lineItems.0.product_search', 'Widget');

        $response->assertSee($active->name);
        $response->assertDontSee($inactive->name);
    }
}
