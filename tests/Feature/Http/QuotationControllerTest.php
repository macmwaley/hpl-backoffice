<?php

namespace Tests\Feature\Http;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotationControllerTest extends TestCase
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

    protected function quotation(array $attributes = []): Quotation
    {
        return Quotation::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            ...$attributes,
        ]);
    }

    public function test_show_is_visible_to_the_owner(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id]);

        $this->actingAs($user)->get(route('quotations.show', $quotation))->assertOk();
    }

    public function test_pdf_is_downloadable_by_the_owner(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        $response = $this->actingAs($user)->get(route('quotations.pdf', $quotation));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    /** Form Fixes & Discounts §3: renders successfully with a discounted line, VAT-exempt or not. */
    public function test_pdf_renders_with_a_discounted_line_item(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'is_vat_exempt' => true]);
        QuotationLineItem::factory()->create([
            'quotation_id' => $quotation->id,
            'unit_price_incl_vat' => 5000,
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'quantity' => 1,
        ]);

        $this->actingAs($user)->get(route('quotations.pdf', $quotation))->assertOk();
    }

    public function test_pdf_renders_with_no_line_items(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id]);

        $this->actingAs($user)->get(route('quotations.pdf', $quotation))->assertOk();
    }

    public function test_pdf_is_forbidden_for_a_colleague(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $owner->id]);

        $this->actingAs($other)->get(route('quotations.pdf', $quotation))->assertForbidden();
    }

    public function test_show_is_forbidden_for_a_colleague(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $owner->id]);

        $this->actingAs($other)->get(route('quotations.show', $quotation))->assertForbidden();
    }

    public function test_owner_can_send_a_draft_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'draft']);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        // send() both transitions the status AND hands back the PDF as the
        // response in one request, per the spec: staff experience "sending"
        // as one action, not a status flip plus a separate export step.
        $response = $this->actingAs($user)->post(route('quotations.send', $quotation));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $quotation->refresh();
        $this->assertSame('sent', $quotation->status);

        $entry = AuditLog::query()->where('document_id', $quotation->id)->sole();
        $this->assertSame('status_changed', $entry->action);
        $this->assertSame('draft', $entry->meta['from']);
        $this->assertSame('sent', $entry->meta['to']);
    }

    public function test_cannot_send_a_quotation_that_is_not_draft(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->post(route('quotations.send', $quotation))->assertForbidden();
    }

    public function test_colleague_cannot_send_someone_elses_draft(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $owner->id, 'status' => 'draft']);

        $this->actingAs($other)->post(route('quotations.send', $quotation))->assertForbidden();
    }

    public function test_owner_can_accept_a_sent_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->post(route('quotations.accept', $quotation))->assertRedirect();

        $this->assertSame('accepted', $quotation->fresh()->status);
    }

    public function test_cannot_accept_a_draft_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'draft']);

        $this->actingAs($user)->post(route('quotations.accept', $quotation))->assertForbidden();

        $this->assertSame('draft', $quotation->fresh()->status);
    }

    public function test_owner_can_reject_a_sent_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->post(route('quotations.reject', $quotation))->assertRedirect();

        $this->assertSame('rejected', $quotation->fresh()->status);
    }

    public function test_branch_manager_can_void_a_colleagues_draft_with_a_reason(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $staff->id, 'status' => 'draft']);

        $this->actingAs($manager)
            ->post(route('quotations.void', $quotation), ['reason' => 'Client no longer needs this'])
            ->assertRedirect();

        $quotation->refresh();
        $this->assertSame('voided', $quotation->status);
        $this->assertSame('Client no longer needs this', $quotation->voided_reason);

        $entry = AuditLog::query()->where('document_id', $quotation->id)->sole();
        $this->assertSame('voided', $entry->action);
        $this->assertSame('Client no longer needs this', $entry->meta['reason']);
    }

    public function test_void_requires_a_reason(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'draft']);

        $this->actingAs($user)
            ->post(route('quotations.void', $quotation), [])
            ->assertSessionHasErrors('reason');

        $this->assertSame('draft', $quotation->fresh()->status);
    }

    public function test_cannot_void_an_already_terminal_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'voided', 'voided_reason' => 'Already voided']);

        $this->actingAs($user)
            ->post(route('quotations.void', $quotation), ['reason' => 'Trying again'])
            ->assertForbidden();

        $this->assertSame('Already voided', $quotation->fresh()->voided_reason);
    }

    /**
     * Voiding a terminal-status quotation (already voided, or converted —
     * which may already have a live Pro Forma) is exactly the "editing a
     * terminal document" case DocumentReopenService exists for. Gate::before
     * would otherwise let Director/IT Officer bypass QuotationPolicy::void()'s
     * terminal-status check entirely (it never even runs for them) — the
     * controller guards this independently so there's no silent path around
     * it for anyone, matching the fulfilled-Pro-Forma precedent.
     */
    public function test_even_director_cannot_void_a_converted_quotation_via_this_endpoint(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'converted']);

        $this->actingAs($director)
            ->post(route('quotations.void', $quotation), ['reason' => 'Director override'])
            ->assertForbidden();

        $this->assertSame('converted', $quotation->fresh()->status);
    }

    /**
     * Same independent-guard principle as void()/converted above, applied to
     * the other three transitions: Gate::before bypasses each policy
     * ability's own FROM-status check for Director/IT Officer, so without
     * ensureStatus() they could silently re-trigger a transition on a
     * quotation that's already past it.
     */
    public function test_even_director_cannot_send_a_quotation_that_is_not_draft(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'sent']);

        $this->actingAs($director)->post(route('quotations.send', $quotation))->assertForbidden();
        $this->assertSame('sent', $quotation->fresh()->status);
    }

    public function test_even_director_cannot_accept_a_quotation_that_is_not_sent(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'draft']);

        $this->actingAs($director)->post(route('quotations.accept', $quotation))->assertForbidden();
        $this->assertSame('draft', $quotation->fresh()->status);
    }

    public function test_even_director_cannot_reject_a_quotation_that_is_not_sent(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'accepted']);

        $this->actingAs($director)->post(route('quotations.reject', $quotation))->assertForbidden();
        $this->assertSame('accepted', $quotation->fresh()->status);
    }

    /**
     * Bug fix (live LAN testing, round 4): the controller-level guards above
     * (ensureStatus()/ensureNotTerminal()) only stop the POST from actually
     * doing anything — they don't stop the show page's @can-gated buttons
     * from RENDERING in the first place for Director/IT Officer, since
     * Gate::before bypasses each policy ability's FROM-status check for
     * those two roles exactly like it does in the controller. Confirmed via
     * live testing: clicking "Mark accepted" on an already-accepted quote
     * showed a raw, unstyled 403 — the button should never have been on the
     * page. These tests assert the buttons themselves are absent, not just
     * that the POST would fail.
     */
    public function test_director_does_not_see_the_accept_button_on_an_already_accepted_quotation(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'accepted']);

        $response = $this->actingAs($director)->get(route('quotations.show', $quotation));

        $response->assertOk();
        $response->assertDontSee('Mark accepted');
        $response->assertDontSee('Mark rejected');
        $response->assertDontSee('Send to client');
        // Still valid from 'accepted': convert, and void (not terminal).
        $response->assertSee('Convert to Pro Forma');
        $response->assertSee('Void');
    }

    public function test_it_officer_does_not_see_invalid_status_buttons_on_a_sent_quotation(): void
    {
        $itOfficer = User::factory()->itOfficer()->create();
        $quotation = $this->quotation(['status' => 'sent']);

        $response = $this->actingAs($itOfficer)->get(route('quotations.show', $quotation));

        $response->assertOk();
        // Already sent: send() is no longer valid.
        $response->assertDontSee('Send to client');
        // Not yet accepted: convert() is not valid.
        $response->assertDontSee('Convert to Pro Forma');
        // Valid from 'sent': accept, reject, void.
        $response->assertSee('Mark accepted');
        $response->assertSee('Mark rejected');
        $response->assertSee('Void');
    }

    public function test_director_sees_no_transition_buttons_on_a_terminal_quotation(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'converted']);

        $response = $this->actingAs($director)->get(route('quotations.show', $quotation));

        $response->assertOk();
        $response->assertDontSee('Send to client');
        $response->assertDontSee('Mark accepted');
        $response->assertDontSee('Mark rejected');
        $response->assertDontSee('Convert to Pro Forma');
        // Terminal: void() is not valid either.
        $response->assertDontSee('Void');
    }

    public function test_other_branch_manager_cannot_void_a_draft(): void
    {
        $otherManager = User::factory()->branchManager($this->rivers)->create();
        $quotation = $this->quotation(['status' => 'draft']);

        $this->actingAs($otherManager)
            ->post(route('quotations.void', $quotation), ['reason' => 'Not my branch'])
            ->assertForbidden();
    }

    public function test_owner_can_convert_an_accepted_quotation(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation([
            'created_by' => $user->id,
            'status' => 'accepted',
            'is_vat_exempt' => false,
            'validity_days' => 5,
        ]);
        QuotationLineItem::factory()->create([
            'quotation_id' => $quotation->id,
            'product_id' => null,
            'item_no' => 1,
            'model' => 'Samsung Remote',
            'description' => 'Samsung remote control',
            'unit_price_incl_vat' => 5000,
            'quantity' => 110,
        ]);

        $response = $this->actingAs($user)->post(route('quotations.convert', $quotation));

        $response->assertRedirect(route('quotations.show', $quotation));

        $quotation->refresh();
        $this->assertSame('converted', $quotation->status);

        $proforma = $quotation->proformaInvoice;
        $this->assertNotNull($proforma);
        $this->assertStringStartsWith('HWP-CBD-PF-', $proforma->doc_number);
        $this->assertSame($quotation->branch_id, $proforma->branch_id);
        $this->assertSame($quotation->client_id, $proforma->client_id);
        $this->assertSame($user->id, $proforma->created_by);
        $this->assertSame(5, $proforma->validity_days);
        $this->assertSame(
            $proforma->invoice_date->copy()->addDays(5)->toDateString(),
            $proforma->expiration_date->toDateString()
        );
        $this->assertSame('draft', $proforma->status);

        $line = $proforma->lineItems->sole();
        $this->assertSame('Samsung Remote', $line->model);
        $this->assertSame('Samsung remote control', $line->description);
        $this->assertSame('5000.00', $line->unit_price_incl_vat);
        $this->assertSame(110, $line->quantity);

        $quotationEntry = AuditLog::query()
            ->where('document_type', 'quotation')
            ->where('document_id', $quotation->id)
            ->sole();
        $this->assertSame('status_changed', $quotationEntry->action);
        $this->assertSame('accepted', $quotationEntry->meta['from']);
        $this->assertSame('converted', $quotationEntry->meta['to']);

        $proformaEntry = AuditLog::query()
            ->where('document_type', 'proforma_invoice')
            ->where('document_id', $proforma->id)
            ->sole();
        $this->assertSame('created', $proformaEntry->action);
        $this->assertSame($quotation->id, $proformaEntry->meta['source_quotation_id']);
    }

    /** Explicit check per the spec's own instruction to confirm this carries over correctly. */
    public function test_is_vat_exempt_carries_over_from_quotation_to_proforma(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'accepted', 'is_vat_exempt' => true]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        $this->actingAs($user)->post(route('quotations.convert', $quotation));

        $this->assertTrue($quotation->fresh()->proformaInvoice->is_vat_exempt);
    }

    /** PDF & Branding Amendments §3/§6: carried over unchanged, same as is_vat_exempt. */
    public function test_care_of_and_terms_carry_over_from_quotation_to_proforma(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation([
            'created_by' => $user->id,
            'status' => 'accepted',
            'care_of' => 'Jane Doe, Procurement',
            'terms' => 'Custom terms with RTGS details',
        ]);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        $this->actingAs($user)->post(route('quotations.convert', $quotation));

        $proforma = $quotation->fresh()->proformaInvoice;
        $this->assertSame('Jane Doe, Procurement', $proforma->care_of);
        $this->assertSame('Custom terms with RTGS details', $proforma->terms);
    }

    /** Form Fixes & Discounts §3: discount carries over on conversion, same as is_vat_exempt/care_of/terms. */
    public function test_discount_carries_over_from_quotation_to_proforma(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'accepted']);
        QuotationLineItem::factory()->create([
            'quotation_id' => $quotation->id,
            'discount_type' => 'percentage',
            'discount_value' => 10,
        ]);

        $this->actingAs($user)->post(route('quotations.convert', $quotation));

        $line = $quotation->fresh()->proformaInvoice->lineItems->sole();
        $this->assertSame('percentage', $line->discount_type);
        $this->assertSame('10.00', $line->discount_value);
    }

    public function test_image_path_carries_over_from_quotation_to_proforma(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'accepted']);
        QuotationLineItem::factory()->create([
            'quotation_id' => $quotation->id,
            'image_path' => 'quote-images/product.webp',
        ]);

        $this->actingAs($user)->post(route('quotations.convert', $quotation));

        $this->assertSame(
            'quote-images/product.webp',
            $quotation->fresh()->proformaInvoice->lineItems->sole()->image_path
        );
    }

    public function test_cannot_convert_a_quotation_that_is_not_accepted(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $user->id, 'status' => 'sent']);

        $this->actingAs($user)->post(route('quotations.convert', $quotation))->assertForbidden();

        $this->assertNull($quotation->fresh()->proformaInvoice);
    }

    public function test_colleague_cannot_convert_someone_elses_accepted_quotation(): void
    {
        $owner = User::factory()->salesStaff($this->cbd)->create();
        $other = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $owner->id, 'status' => 'accepted']);

        $this->actingAs($other)->post(route('quotations.convert', $quotation))->assertForbidden();
    }

    public function test_branch_manager_can_convert_a_colleagues_accepted_quotation(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $staff = User::factory()->salesStaff($this->cbd)->create();
        $quotation = $this->quotation(['created_by' => $staff->id, 'status' => 'accepted']);
        QuotationLineItem::factory()->create(['quotation_id' => $quotation->id]);

        $this->actingAs($manager)->post(route('quotations.convert', $quotation))->assertRedirect();

        $this->assertSame('converted', $quotation->fresh()->status);
    }

    /**
     * Same independent-guard principle as the other four transitions:
     * Gate::before bypasses convert()'s "must be accepted" check entirely
     * for Director/IT Officer, since it never calls the policy method for
     * them. Without ensureStatus() here, a Director could convert a draft
     * quotation straight into a Pro Forma.
     */
    public function test_even_director_cannot_convert_a_quotation_that_is_not_accepted(): void
    {
        $director = User::factory()->director()->create();
        $quotation = $this->quotation(['status' => 'draft']);

        $this->actingAs($director)->post(route('quotations.convert', $quotation))->assertForbidden();

        $this->assertSame('draft', $quotation->fresh()->status);
        $this->assertNull($quotation->fresh()->proformaInvoice);
    }
}
