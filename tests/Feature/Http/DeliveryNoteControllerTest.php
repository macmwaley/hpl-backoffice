<?php

namespace Tests\Feature\Http;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\DeliveryNoteLineItem;
use App\Models\ProformaInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * show()/pdf()/issued()/void(), mirroring QuotationControllerTest's and
 * ProformaInvoiceControllerTest's transition and Gate::before-bypass test
 * patterns exactly — including the 'even Director cannot X' cases, since
 * that's precisely the bug class this whole build has been guarding
 * against proactively (see DeliveryNoteController's docblock).
 */
class DeliveryNoteControllerTest extends TestCase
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

    protected function deliveryNote(array $attributes = []): DeliveryNote
    {
        return DeliveryNote::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            ...$attributes,
        ]);
    }

    // --- view/pdf --------------------------------------------------------

    public function test_show_is_visible_to_the_issuer(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id]);

        $this->actingAs($user)->get(route('delivery-notes.show', $note))->assertOk();
    }

    public function test_show_is_forbidden_for_a_colleague(): void
    {
        $owner = User::factory()->storekeeper($this->cbd)->create();
        $other = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $owner->id]);

        $this->actingAs($other)->get(route('delivery-notes.show', $note))->assertForbidden();
    }

    public function test_pdf_is_downloadable_by_the_issuer(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id]);
        DeliveryNoteLineItem::factory()->create(['delivery_note_id' => $note->id]);

        $response = $this->actingAs($user)->get(route('delivery-notes.pdf', $note));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_pdf_renders_with_no_line_items(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id]);

        $this->actingAs($user)->get(route('delivery-notes.pdf', $note))->assertOk();
    }

    public function test_director_can_view_any_branchs_delivery_note(): void
    {
        $director = User::factory()->director()->create();
        $note = $this->deliveryNote(['branch_id' => $this->rivers->id]);

        $this->actingAs($director)->get(route('delivery-notes.show', $note))->assertOk();
    }

    // --- issued(): Draft → Issued ----------------------------------------

    public function test_issuer_can_mark_a_draft_note_issued(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id, 'status' => 'draft']);
        DeliveryNoteLineItem::factory()->create(['delivery_note_id' => $note->id]);

        // Same one-action-does-both pattern as Quotation/Pro Forma's send():
        // flips status AND hands back the PDF in one request.
        $response = $this->actingAs($user)->post(route('delivery-notes.issued', $note));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $note->refresh();
        $this->assertSame('issued', $note->status);

        $entry = AuditLog::query()->where('document_id', $note->id)->sole();
        $this->assertSame('status_changed', $entry->action);
        $this->assertSame('draft', $entry->meta['from']);
        $this->assertSame('issued', $entry->meta['to']);
    }

    public function test_cannot_mark_issued_a_note_that_is_not_draft(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id, 'status' => 'issued']);

        $this->actingAs($user)->post(route('delivery-notes.issued', $note))->assertForbidden();
    }

    public function test_colleague_cannot_mark_issued_someone_elses_draft(): void
    {
        $owner = User::factory()->storekeeper($this->cbd)->create();
        $other = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $owner->id, 'status' => 'draft']);

        $this->actingAs($other)->post(route('delivery-notes.issued', $note))->assertForbidden();
    }

    /**
     * Gate::before grants Director/IT Officer every ability on name alone,
     * so DeliveryNotePolicy::issued()'s own "must be draft" check never
     * even runs for them — without ensureStatus() they could silently
     * re-issue an already-issued Delivery Note.
     */
    public function test_even_director_cannot_mark_issued_a_note_that_is_not_draft(): void
    {
        $director = User::factory()->director()->create();
        $note = $this->deliveryNote(['status' => 'issued']);

        $this->actingAs($director)->post(route('delivery-notes.issued', $note))->assertForbidden();
        $this->assertSame('issued', $note->fresh()->status);
    }

    // --- void(): any non-terminal → Voided --------------------------------

    public function test_branch_manager_can_void_a_colleagues_draft_with_a_reason(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $storekeeper = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $storekeeper->id, 'status' => 'draft']);

        $this->actingAs($manager)
            ->post(route('delivery-notes.void', $note), ['reason' => 'Wrong items picked'])
            ->assertRedirect();

        $this->assertSame('voided', $note->fresh()->status);

        // No voided_reason column on delivery_notes — the reason lives only
        // in the audit log, unlike Quotation/ProformaInvoice.
        $entry = AuditLog::query()->where('document_id', $note->id)->sole();
        $this->assertSame('voided', $entry->action);
        $this->assertSame('Wrong items picked', $entry->meta['reason']);
    }

    public function test_void_requires_a_reason(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id, 'status' => 'draft']);

        $this->actingAs($user)
            ->post(route('delivery-notes.void', $note), [])
            ->assertSessionHasErrors('reason');

        $this->assertSame('draft', $note->fresh()->status);
    }

    public function test_cannot_void_an_already_voided_note(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $note = $this->deliveryNote(['issued_by' => $user->id, 'status' => 'voided']);

        $this->actingAs($user)
            ->post(route('delivery-notes.void', $note), ['reason' => 'Trying again'])
            ->assertForbidden();
    }

    public function test_other_branch_manager_cannot_void_a_draft(): void
    {
        $otherManager = User::factory()->branchManager($this->rivers)->create();
        $note = $this->deliveryNote(['status' => 'draft']);

        $this->actingAs($otherManager)
            ->post(route('delivery-notes.void', $note), ['reason' => 'Not my branch'])
            ->assertForbidden();
    }

    /**
     * Same independent-guard principle as issued() above: Gate::before
     * bypasses DeliveryNotePolicy::void()'s terminal-status check entirely
     * for Director/IT Officer, so ensureNotTerminal() is what actually
     * stops a Director from silently re-voiding an already-voided note.
     */
    public function test_even_director_cannot_void_an_already_voided_note_via_this_endpoint(): void
    {
        $director = User::factory()->director()->create();
        $note = $this->deliveryNote(['status' => 'voided']);

        $this->actingAs($director)
            ->post(route('delivery-notes.void', $note), ['reason' => 'Director override'])
            ->assertForbidden();
    }

    // --- Show page button visibility --------------------------------------

    /**
     * Same bug class as the Quotation/Pro Forma show pages: @can alone
     * isn't enough, since Gate::before bypasses the policy's own
     * FROM-status checks for Director/IT Officer. Built with the explicit
     *
     * @if($deliveryNote->status === '...') guards from the start.
     */
    public function test_director_does_not_see_the_issued_button_on_an_already_issued_note(): void
    {
        $director = User::factory()->director()->create();
        $note = $this->deliveryNote(['status' => 'issued']);

        $response = $this->actingAs($director)->get(route('delivery-notes.show', $note));

        $response->assertOk();
        $response->assertDontSee('Mark issued');
        // Not terminal: void() is still valid.
        $response->assertSee('Void');
    }

    public function test_director_sees_no_transition_buttons_on_a_voided_note(): void
    {
        $director = User::factory()->director()->create();
        $note = $this->deliveryNote(['status' => 'voided']);

        $response = $this->actingAs($director)->get(route('delivery-notes.show', $note));

        $response->assertOk();
        $response->assertDontSee('Mark issued');
        $response->assertDontSee('Void');
    }

    public function test_director_sees_the_issued_button_on_a_draft_note(): void
    {
        $director = User::factory()->director()->create();
        $note = $this->deliveryNote(['status' => 'draft']);

        $response = $this->actingAs($director)->get(route('delivery-notes.show', $note));

        $response->assertOk();
        $response->assertSee('Mark issued');
        $response->assertSee('Void');
    }

    // --- create() with ?proforma_invoice_id= (the Pro Forma show page's prefill button) ---

    public function test_create_page_loads_with_a_viewable_proforma_prefill(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $proforma = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $user->id,
            'status' => 'fulfilled',
        ]);

        $response = $this->actingAs($user)->get(route('delivery-notes.create', ['proforma_invoice_id' => $proforma->id]));

        $response->assertOk();
        $response->assertSee($proforma->doc_number);
    }

    /**
     * The query string is resolved and view()-authorized by the controller,
     * not just handed to the form — a crafted proforma_invoice_id must not
     * leak another branch's/colleague's Pro Forma client and line-item
     * details into a prefilled form the requester never had view rights to.
     */
    public function test_create_page_is_forbidden_when_prefilling_from_a_proforma_the_user_cannot_view(): void
    {
        $owner = User::factory()->storekeeper($this->cbd)->create();
        $other = User::factory()->storekeeper($this->cbd)->create();
        $proforma = ProformaInvoice::factory()->create([
            'branch_id' => $this->cbd->id,
            'client_id' => $this->client->id,
            'created_by' => $owner->id,
        ]);

        $this->actingAs($other)
            ->get(route('delivery-notes.create', ['proforma_invoice_id' => $proforma->id]))
            ->assertForbidden();
    }
}
