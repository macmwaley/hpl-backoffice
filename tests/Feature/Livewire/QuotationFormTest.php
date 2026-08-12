<?php

namespace Tests\Feature\Livewire;

use App\Livewire\QuotationForm;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuotationFormTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->client = Client::factory()->create(['name' => 'Acme Hardware Ltd', 'tax_exempt' => false]);
    }

    public function test_branch_scoped_user_does_not_see_a_branch_selector_and_creates_against_their_own_branch(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->assertDontSee('Select branch')
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Samsung 55" TV')
            ->set('lineItems.0.unit_price_incl_vat', 1160)
            ->set('lineItems.0.quantity', 1)
            ->call('save');

        $quotation = Quotation::query()->sole();
        $this->assertSame($this->cbd->id, $quotation->branch_id);
        $this->assertSame('draft', $quotation->status);
        $this->assertSame($user->id, $quotation->created_by);
        $this->assertStringStartsWith('HWP-CBD-QT-', $quotation->doc_number);
    }

    public function test_director_must_select_a_branch_to_create_a_quotation(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.unit_price_incl_vat', 500)
            ->set('lineItems.0.quantity', 1)
            ->call('save')
            ->assertHasErrors(['branchId' => 'required']);

        $this->assertSame(0, Quotation::query()->count());
    }

    public function test_director_can_create_a_quotation_after_selecting_a_branch(): void
    {
        $user = User::factory()->director()->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('branchId', $this->cbd->id)
            ->set('lineItems.0.description', 'Custom item')
            ->set('lineItems.0.unit_price_incl_vat', 500)
            ->set('lineItems.0.quantity', 1)
            ->call('save');

        $this->assertSame($this->cbd->id, Quotation::query()->sole()->branch_id);
    }

    public function test_selecting_a_client_prefills_vat_exempt_from_the_client(): void
    {
        $exemptClient = Client::factory()->create(['tax_exempt' => true]);
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $exemptClient->id)
            ->assertSet('isVatExempt', true);
    }

    public function test_vat_exempt_toggle_zeroes_out_computed_vat_on_all_lines(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        $component = Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.unit_price_incl_vat', 1160)
            ->set('lineItems.0.quantity', 1);

        $notExempt = $component->get('computedLineItems');
        $this->assertSame(160.0, $notExempt[0]['vat_amount_unit']);

        $component->set('isVatExempt', true);
        $exempt = $component->get('computedLineItems');
        $this->assertSame(0.0, $exempt[0]['vat_amount_unit']);
        $this->assertSame(1160.0, $exempt[0]['ex_vat_unit']);
    }

    public function test_selecting_a_product_prefills_the_line_item(): void
    {
        $product = Product::factory()->create(['name' => 'LG 43" TV', 'model' => 'LG-43UQ', 'unit_price' => 45000]);
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.product_search', 'LG')
            ->call('selectProduct', 0, $product->id)
            ->assertSet('lineItems.0.product_id', $product->id)
            ->assertSet('lineItems.0.description', 'LG 43" TV')
            ->assertSet('lineItems.0.model', 'LG-43UQ')
            ->assertSet('lineItems.0.unit_price_incl_vat', 45000.0);
    }

    public function test_add_and_remove_line_item(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->assertCount('lineItems', 1)
            ->call('addLineItem')
            ->assertCount('lineItems', 2)
            ->call('removeLineItem', 0)
            ->assertCount('lineItems', 1);
    }

    public function test_save_requires_a_client_and_at_least_one_valid_line_item(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('save')
            ->assertHasErrors(['clientId' => 'required', 'lineItems.0.description' => 'required']);

        $this->assertSame(0, Quotation::query()->count());
    }

    public function test_saving_dispatches_quotation_saved_event(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        $component = Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Item')
            ->set('lineItems.0.unit_price_incl_vat', 100)
            ->set('lineItems.0.quantity', 1)
            ->call('save');

        $quotation = Quotation::query()->sole();
        $component->assertDispatched('quotation-saved', quotationId: $quotation->id);
    }

    public function test_editing_an_existing_draft_prefills_all_fields_and_line_items(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'draft',
            'is_vat_exempt' => true,
        ]);
        QuotationLineItem::factory()->create([
            'quotation_id' => $quotation->id,
            'description' => 'Existing line',
            'unit_price_incl_vat' => 2000,
            'quantity' => 3,
        ]);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertSet('clientName', 'Acme Hardware Ltd')
            ->assertSet('isVatExempt', true)
            ->assertSet('lineItems.0.description', 'Existing line')
            ->assertSet('lineItems.0.quantity', 3);
    }

    public function test_saving_an_edit_replaces_line_items_rather_than_appending(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'draft',
        ]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->set('lineItems.0.description', 'Replaced line')
            ->set('lineItems.0.unit_price_incl_vat', 999)
            ->set('lineItems.0.quantity', 2)
            ->call('save');

        $lines = $quotation->fresh()->lineItems;
        $this->assertCount(1, $lines);
        $this->assertSame('Replaced line', $lines->first()->description);
    }

    public function test_editing_preserves_the_original_doc_number(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'doc_number' => 'HWP-CBD-QT-05-0626',
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'draft',
        ]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->call('save');

        $this->assertSame('HWP-CBD-QT-05-0626', $quotation->fresh()->doc_number);
    }

    public function test_sales_staff_cannot_edit_a_colleagues_quotation(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $owner->id,
            'status' => 'draft',
        ]);

        // Livewire converts an AuthorizationException thrown during mount()
        // into a 403 response rather than letting it propagate as a raw PHP
        // exception to the test (see RequestBroker's withoutExceptionHandling
        // exclusion list) — assertForbidden(), not expectException(), is the
        // correct way to observe this.
        Livewire::actingAs($other)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertForbidden();
    }

    public function test_cannot_edit_a_quotation_that_is_no_longer_draft(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'sent',
        ]);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertForbidden();
    }
}
