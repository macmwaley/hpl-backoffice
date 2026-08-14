<?php

namespace Tests\Feature\Http;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ProformaInvoice;
use App\Models\ProformaLineItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Minimal Pro Forma slice: show()/pdf() only, mirroring
 * QuotationControllerTest's equivalent coverage against
 * ProformaInvoicePolicy's actual rules (branch_manager: same branch;
 * sales_staff/storekeeper: creator only).
 */
class ProformaInvoiceControllerTest extends TestCase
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
        $this->client = Client::factory()->create();
    }

    protected function proformaInvoice(array $attributes = []): ProformaInvoice
    {
        return ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            ...$attributes,
        ]);
    }

    public function test_show_is_visible_to_the_owner(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id]);

        $this->actingAs($user)->get(route('proforma-invoices.show', $proformaInvoice))->assertOk();
    }

    public function test_show_is_forbidden_for_a_colleague(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $owner->id]);

        $this->actingAs($other)->get(route('proforma-invoices.show', $proformaInvoice))->assertForbidden();
    }

    public function test_show_is_visible_to_the_branch_manager(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $staff->id]);

        $this->actingAs($manager)->get(route('proforma-invoices.show', $proformaInvoice))->assertOk();
    }

    public function test_show_is_forbidden_for_a_manager_of_another_branch(): void
    {
        $otherManager = User::factory()->branchManager($this->rivers)->create();
        $proformaInvoice = $this->proformaInvoice();

        $this->actingAs($otherManager)->get(route('proforma-invoices.show', $proformaInvoice))->assertForbidden();
    }

    public function test_pdf_is_downloadable_by_the_owner(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id]);
        ProformaLineItem::factory()->create(['proforma_invoice_id' => $proformaInvoice->id]);

        $response = $this->actingAs($user)->get(route('proforma-invoices.pdf', $proformaInvoice));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_pdf_renders_with_a_discounted_vat_exempt_line_item(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'is_vat_exempt' => true]);
        ProformaLineItem::factory()->create([
            'proforma_invoice_id' => $proformaInvoice->id,
            'unit_price_incl_vat' => 5000,
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'quantity' => 1,
        ]);

        $this->actingAs($user)->get(route('proforma-invoices.pdf', $proformaInvoice))->assertOk();
    }

    public function test_pdf_renders_with_no_line_items(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id]);

        $this->actingAs($user)->get(route('proforma-invoices.pdf', $proformaInvoice))->assertOk();
    }

    public function test_pdf_is_forbidden_for_a_colleague(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $owner->id]);

        $this->actingAs($other)->get(route('proforma-invoices.pdf', $proformaInvoice))->assertForbidden();
    }

    public function test_director_can_view_any_branchs_proforma_invoice(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['branch_id' => $this->rivers->id]);

        $this->actingAs($director)->get(route('proforma-invoices.show', $proformaInvoice))->assertOk();
    }
}
