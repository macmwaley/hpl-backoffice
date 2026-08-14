<?php

namespace Tests\Feature\Http;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ProformaInvoice;
use App\Models\ProformaLineItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * show()/pdf() (mirroring QuotationControllerTest's equivalent coverage
 * against ProformaInvoicePolicy's actual rules) plus the status-transition
 * lifecycle: send()/fulfilled()/void(), mirroring QuotationControllerTest's
 * transition and Gate::before-bypass test patterns exactly — including the
 * 'even Director cannot X' cases, since that's precisely the bug class
 * (Gate::before bypassing a policy's own FROM-status check for Director/IT
 * Officer) this round is guarding against proactively rather than waiting
 * to discover it again the way the Quotation show page's buttons did.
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

    // --- send(): Draft → Sent ------------------------------------------

    public function test_owner_can_send_a_draft_proforma_invoice(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'status' => 'draft']);
        ProformaLineItem::factory()->create(['proforma_invoice_id' => $proformaInvoice->id]);

        // Same one-action-does-both pattern as Quotation's send(): flips
        // status AND hands back the PDF in one request.
        $response = $this->actingAs($user)->post(route('proforma-invoices.send', $proformaInvoice));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $proformaInvoice->refresh();
        $this->assertSame('sent', $proformaInvoice->status);

        $entry = AuditLog::query()->where('document_id', $proformaInvoice->id)->sole();
        $this->assertSame('status_changed', $entry->action);
        $this->assertSame('draft', $entry->meta['from']);
        $this->assertSame('sent', $entry->meta['to']);
    }

    public function test_cannot_send_a_proforma_invoice_that_is_not_draft(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->post(route('proforma-invoices.send', $proformaInvoice))->assertForbidden();
    }

    public function test_colleague_cannot_send_someone_elses_draft_proforma_invoice(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $owner->id, 'status' => 'draft']);

        $this->actingAs($other)->post(route('proforma-invoices.send', $proformaInvoice))->assertForbidden();
    }

    /**
     * Gate::before grants Director/IT Officer every ability on name alone,
     * so ProformaInvoicePolicy::send()'s own "must be draft" check never
     * even runs for them — without ProformaInvoiceController::ensureStatus()
     * they could silently re-send an already-sent Pro Forma.
     */
    public function test_even_director_cannot_send_a_proforma_invoice_that_is_not_draft(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'sent']);

        $this->actingAs($director)->post(route('proforma-invoices.send', $proformaInvoice))->assertForbidden();
        $this->assertSame('sent', $proformaInvoice->fresh()->status);
    }

    // --- fulfilled(): Sent → Fulfilled ----------------------------------

    public function test_owner_can_mark_a_sent_proforma_invoice_fulfilled(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->post(route('proforma-invoices.fulfilled', $proformaInvoice))->assertRedirect();

        $this->assertSame('fulfilled', $proformaInvoice->fresh()->status);
    }

    public function test_cannot_mark_fulfilled_a_draft_proforma_invoice(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'status' => 'draft']);

        $this->actingAs($user)->post(route('proforma-invoices.fulfilled', $proformaInvoice))->assertForbidden();
        $this->assertSame('draft', $proformaInvoice->fresh()->status);
    }

    public function test_even_director_cannot_mark_fulfilled_a_proforma_invoice_that_is_not_sent(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'draft']);

        $this->actingAs($director)->post(route('proforma-invoices.fulfilled', $proformaInvoice))->assertForbidden();
        $this->assertSame('draft', $proformaInvoice->fresh()->status);
    }

    // --- void(): any non-terminal → Voided ------------------------------

    public function test_branch_manager_can_void_a_colleagues_draft_with_a_reason(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $staff->id, 'status' => 'draft']);

        $this->actingAs($manager)
            ->post(route('proforma-invoices.void', $proformaInvoice), ['reason' => 'Client no longer needs this'])
            ->assertRedirect();

        $proformaInvoice->refresh();
        $this->assertSame('voided', $proformaInvoice->status);
        $this->assertSame('Client no longer needs this', $proformaInvoice->voided_reason);

        $entry = AuditLog::query()->where('document_id', $proformaInvoice->id)->sole();
        $this->assertSame('voided', $entry->action);
        $this->assertSame('Client no longer needs this', $entry->meta['reason']);
    }

    public function test_void_requires_a_reason(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'status' => 'draft']);

        $this->actingAs($user)
            ->post(route('proforma-invoices.void', $proformaInvoice), [])
            ->assertSessionHasErrors('reason');

        $this->assertSame('draft', $proformaInvoice->fresh()->status);
    }

    public function test_cannot_void_an_already_terminal_proforma_invoice(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $proformaInvoice = $this->proformaInvoice(['created_by' => $user->id, 'status' => 'voided', 'voided_reason' => 'Already voided']);

        $this->actingAs($user)
            ->post(route('proforma-invoices.void', $proformaInvoice), ['reason' => 'Trying again'])
            ->assertForbidden();

        $this->assertSame('Already voided', $proformaInvoice->fresh()->voided_reason);
    }

    public function test_other_branch_manager_cannot_void_a_draft(): void
    {
        $otherManager = User::factory()->branchManager($this->rivers)->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'draft']);

        $this->actingAs($otherManager)
            ->post(route('proforma-invoices.void', $proformaInvoice), ['reason' => 'Not my branch'])
            ->assertForbidden();
    }

    /**
     * Same independent-guard principle as the send()/fulfilled() Director
     * tests above, applied to void(): Gate::before bypasses
     * ProformaInvoicePolicy::void()'s terminal-status check entirely for
     * Director/IT Officer, so ensureNotTerminal() is what actually stops a
     * Director from silently re-voiding an already-fulfilled Pro Forma
     * through this endpoint.
     */
    public function test_even_director_cannot_void_a_fulfilled_proforma_invoice_via_this_endpoint(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'fulfilled']);

        $this->actingAs($director)
            ->post(route('proforma-invoices.void', $proformaInvoice), ['reason' => 'Director override'])
            ->assertForbidden();

        $this->assertSame('fulfilled', $proformaInvoice->fresh()->status);
    }

    // --- Show page button visibility (the exact bug class this round guards against) ---

    /**
     * Same bug class as the Quotation show page (CLAUDE.md): @can alone
     * isn't enough, since Gate::before bypasses ProformaInvoicePolicy's own
     * FROM-status checks for Director/IT Officer. Built with the explicit
     *
     * @if($proformaInvoice->status === '...') guards from the start here,
     * rather than discovered via a live bug report a second time — these
     * tests assert the buttons themselves are absent, not just that the
     * POST would fail.
     */
    public function test_director_does_not_see_invalid_status_buttons_on_a_sent_proforma_invoice(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'sent']);

        $response = $this->actingAs($director)->get(route('proforma-invoices.show', $proformaInvoice));

        $response->assertOk();
        // Already sent: send() is no longer valid.
        $response->assertDontSee('Send to client');
        // Valid from 'sent': fulfilled, void.
        $response->assertSee('Mark fulfilled');
        $response->assertSee('Void');
    }

    public function test_director_does_not_see_the_fulfilled_button_on_a_draft_proforma_invoice(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'draft']);

        $response = $this->actingAs($director)->get(route('proforma-invoices.show', $proformaInvoice));

        $response->assertOk();
        $response->assertSee('Send to client');
        $response->assertDontSee('Mark fulfilled');
        $response->assertSee('Void');
    }

    public function test_director_sees_no_transition_buttons_on_a_fulfilled_proforma_invoice(): void
    {
        $director = User::factory()->director()->create();
        $proformaInvoice = $this->proformaInvoice(['status' => 'fulfilled']);

        $response = $this->actingAs($director)->get(route('proforma-invoices.show', $proformaInvoice));

        $response->assertOk();
        $response->assertDontSee('Send to client');
        $response->assertDontSee('Mark fulfilled');
        // Terminal: void() is not valid either.
        $response->assertDontSee('Void');
        // But this is precisely the status the "Create Delivery Note" prefill button requires.
        $response->assertSee('Create Delivery Note');
    }

    /**
     * The prefill button is scoped to Fulfilled only — not "any non-terminal
     * status" like void(), and not every other status either. draft/sent/
     * voided/expired must never show it.
     */
    public function test_create_delivery_note_button_only_shows_on_a_fulfilled_proforma_invoice(): void
    {
        $director = User::factory()->director()->create();

        foreach (['draft', 'sent', 'voided', 'expired'] as $status) {
            $proformaInvoice = $this->proformaInvoice(['status' => $status]);

            $response = $this->actingAs($director)->get(route('proforma-invoices.show', $proformaInvoice));

            $response->assertOk();
            $response->assertDontSee('Create Delivery Note');
        }
    }
}
