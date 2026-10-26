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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    /**
     * PDF & Branding Amendments §4: exemption drops the VAT portion from
     * what's charged, rather than just zeroing the VAT column for display —
     * ex_vat_unit is 1000.0 (the true ex-VAT price) either way, not 1160.0.
     */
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
        $this->assertSame(1000.0, $exempt[0]['ex_vat_unit']);
        $this->assertSame(1000.0, $exempt[0]['line_total_incl_vat']);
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

    public function test_new_form_renders_the_client_picker_component(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->assertSeeLivewire('client-picker')
            ->assertDontSee("@livewire('client-picker', [])");
    }

    public function test_jpeg_image_upload_is_persisted_with_the_line_item(): void
    {
        Storage::fake('public');
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Item with image')
            ->set('lineItems.0.unit_price_incl_vat', 100)
            ->set('lineItems.0.quantity', 1)
            ->set('lineImages.0', UploadedFile::fake()->image('product.jpg', 300, 300))
            ->call('save')
            ->assertHasNoErrors();

        $imagePath = Quotation::query()->sole()->lineItems->sole()->image_path;
        $this->assertNotNull($imagePath);
        Storage::disk('public')->assertExists($imagePath);
    }

    public function test_removing_an_existing_image_clears_the_path_and_deletes_the_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('quote-images/existing.jpg', 'image-data');
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'draft',
        ]);
        QuotationLineItem::factory()->create([
            'quotation_id' => $quotation->id,
            'image_path' => 'quote-images/existing.jpg',
        ]);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertSet('lineItems.0.image_path', 'quote-images/existing.jpg')
            ->call('removeLineImage', 0)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($quotation->fresh()->lineItems->sole()->image_path);
        Storage::disk('public')->assertMissing('quote-images/existing.jpg');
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

    /**
     * Form Fixes round 2, §1 bug fix: a successful save must redirect to
     * show() — this is the actual user-visible confirmation a save
     * succeeded. The dispatch('quotation-saved') this replaced was never
     * listened to anywhere, so a successful save previously looked
     * identical to a no-op, especially in edit mode (see the equivalent
     * edit-mode test below for why edit mode specifically exposed this).
     */
    public function test_saving_redirects_to_the_quotation_show_page(): void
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
        $component->assertRedirect(route('quotations.show', $quotation));
    }

    public function test_saving_flashes_a_success_message_with_the_doc_number(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Item')
            ->set('lineItems.0.unit_price_incl_vat', 100)
            ->set('lineItems.0.quantity', 1)
            ->call('save');

        $quotation = Quotation::query()->sole();
        $this->assertSame(
            "Quotation {$quotation->doc_number} saved successfully.",
            session('success')
        );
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

    /**
     * The exact reported bug: "after making changes on QuotationForm in
     * edit mode, clicking Save has no visible effect." Root cause was that
     * a successful save never redirected or flashed anything — invisible in
     * create mode, where $quotation flipping from null to real already
     * changes the DOM (the "Editing draft ..." text appears, the button
     * label changes), but in edit mode $quotation was already set, so nothing
     * in the DOM changed at all after a successful save. This test is edit
     * mode specifically, matching the reported scenario.
     */
    public function test_saving_an_edit_redirects_to_the_show_page(): void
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
            ->set('lineItems.0.description', 'Changed description')
            ->call('save')
            ->assertRedirect(route('quotations.show', $quotation));

        $this->assertSame(
            "Quotation {$quotation->doc_number} saved successfully.",
            session('success')
        );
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

    /** PDF & Branding Amendments §6: pre-filled once when a new form loads. */
    public function test_terms_are_prefilled_with_a_sensible_default_on_a_new_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->assertSet('terms', fn ($terms) => str_contains($terms, 'Price Incl 16% VAT')
                && str_contains($terms, 'Payment: COD')
                && str_contains($terms, 'Validity - 7 days'));
    }

    public function test_default_terms_reflect_vat_exempt_status(): void
    {
        $exemptClient = Client::factory()->create(['tax_exempt' => true]);
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $exemptClient->id)
            ->assertSet('terms', fn ($terms) => str_contains($terms, 'VAT Exempt — price excludes VAT'));
    }

    /** PDF & Branding Amendments §3/§6: care_of and staff-edited terms both persist. */
    public function test_saving_persists_care_of_and_edited_terms(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('careOf', 'Jane Doe, Procurement')
            ->set('terms', "Price Incl 16% VAT\nPayment: RTGS to Account 12345\nValidity - 7 days")
            ->set('lineItems.0.description', 'Item')
            ->set('lineItems.0.unit_price_incl_vat', 100)
            ->set('lineItems.0.quantity', 1)
            ->call('save');

        $quotation = Quotation::query()->sole();
        $this->assertSame('Jane Doe, Procurement', $quotation->care_of);
        $this->assertStringContainsString('RTGS to Account 12345', $quotation->terms);
    }

    public function test_care_of_and_terms_are_optional(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('careOf', '')
            ->set('terms', '')
            ->set('lineItems.0.description', 'Item')
            ->set('lineItems.0.unit_price_incl_vat', 100)
            ->set('lineItems.0.quantity', 1)
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_editing_prefills_care_of_and_terms_from_the_existing_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'draft',
            'care_of' => 'John Smith',
            'terms' => 'Custom terms for this client',
        ]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertSet('careOf', 'John Smith')
            ->assertSet('terms', 'Custom terms for this client');
    }

    /**
     * Form Fixes round 2, §2: Save disabled until dirty. isDirty compares
     * against a snapshot taken at the end of mount(), not Livewire's native
     * $wire.dirty() (see the property's docblock for why — a mid-edit
     * round-trip, like selecting a client, would incorrectly reset native
     * dirty-tracking to "clean").
     */
    public function test_is_dirty_is_false_immediately_after_mount(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->assertSet('isDirty', false);
    }

    public function test_is_dirty_becomes_true_after_editing_a_line_item(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.description', 'Something typed')
            ->assertSet('isDirty', true);
    }

    /**
     * The specific scenario that rules out relying on Livewire's native
     * $wire.dirty(): selecting a client is a real mid-edit round-trip
     * (onClientSelected() is a server-side listener call), and the form
     * must still register as dirty afterward, comparing against the
     * ORIGINAL mount() state, not the state as of that round-trip.
     */
    public function test_is_dirty_survives_the_client_selection_round_trip(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->assertSet('isDirty', true);
    }

    public function test_is_dirty_on_edit_is_false_until_something_actually_changes(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'draft',
        ]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        $component = Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertSet('isDirty', false);

        $component->set('careOf', 'Someone new')->assertSet('isDirty', true);
    }

    /** Form Fixes & Discounts §3: live totals reflect the discount immediately. */
    public function test_percentage_discount_reflects_in_live_computed_totals(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        $component = Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.unit_price_incl_vat', 5000)
            ->set('lineItems.0.quantity', 1)
            ->set('lineItems.0.discount_type', 'percentage')
            ->set('lineItems.0.discount_value', 10);

        $computed = $component->get('computedLineItems');
        $this->assertSame(4500.0, $computed[0]['effective_unit_price_incl_vat']);
        $this->assertSame(4500.0, $computed[0]['line_total_incl_vat']);

        $totals = $component->get('totals');
        $this->assertSame(4500.0, $totals['grand_total_incl_vat']);
    }

    public function test_fixed_discount_reflects_in_live_computed_totals(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        $component = Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.unit_price_incl_vat', 5000)
            ->set('lineItems.0.quantity', 1)
            ->set('lineItems.0.discount_type', 'fixed')
            ->set('lineItems.0.discount_value', 500);

        $computed = $component->get('computedLineItems');
        $this->assertSame(4500.0, $computed[0]['effective_unit_price_incl_vat']);
    }

    /** No discount selected ("" from the <select>) must behave as no discount at all. */
    public function test_no_discount_selected_leaves_price_unchanged(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        $component = Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.unit_price_incl_vat', 5000)
            ->set('lineItems.0.quantity', 1)
            ->set('lineItems.0.discount_type', '');

        $computed = $component->get('computedLineItems');
        $this->assertSame(5000.0, $computed[0]['effective_unit_price_incl_vat']);
    }

    public function test_percentage_discount_over_100_is_rejected_at_save(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Item')
            ->set('lineItems.0.unit_price_incl_vat', 5000)
            ->set('lineItems.0.quantity', 1)
            ->set('lineItems.0.discount_type', 'percentage')
            ->set('lineItems.0.discount_value', 150)
            ->call('save')
            ->assertHasErrors(['lineItems.0.discount_value']);

        $this->assertSame(0, Quotation::query()->count());
    }

    /**
     * Full round trip: discount survives save() and reload — not just a
     * live-computation concern.
     */
    public function test_discount_persists_and_is_restored_on_edit(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->call('onClientSelected', $this->client->id)
            ->set('lineItems.0.description', 'Item')
            ->set('lineItems.0.unit_price_incl_vat', 5000)
            ->set('lineItems.0.quantity', 1)
            ->set('lineItems.0.discount_type', 'percentage')
            ->set('lineItems.0.discount_value', 10)
            ->call('save');

        $quotation = Quotation::query()->sole();
        $line = $quotation->lineItems->sole();
        $this->assertSame('percentage', $line->discount_type);
        $this->assertSame('10.00', $line->discount_value);

        Livewire::actingAs($user)
            ->test(QuotationForm::class, ['quotation' => $quotation])
            ->assertSet('lineItems.0.discount_type', 'percentage')
            ->assertSet('lineItems.0.discount_value', 10.0);
    }

    /**
     * Confirmed (not assumed) during the Product Catalogue QA pass:
     * productResultsFor() already filters where('active', true) — this
     * pins that behavior as a regression test now that deactivating a
     * product is actually reachable through the UI (ProductController),
     * not just a theoretical DB state.
     */
    public function test_product_search_excludes_inactive_products(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $active = Product::factory()->create(['name' => 'Active Widget', 'active' => true]);
        $inactive = Product::factory()->create(['name' => 'Discontinued Widget', 'active' => false]);

        $response = Livewire::actingAs($user)
            ->test(QuotationForm::class)
            ->set('lineItems.0.product_search', 'Widget');

        $response->assertSee($active->name);
        $response->assertDontSee($inactive->name);
    }
}
