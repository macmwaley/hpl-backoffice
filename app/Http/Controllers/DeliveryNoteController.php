<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DeliveryNote;
use App\Models\ProformaInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Delivery Note / Goods Issued — the last document type in the backlog.
 * Simpler lifecycle than Quotation/Pro Forma: Draft → Issued → (terminal)
 * Voided only, no accept/reject/convert. create() is page-hosting only —
 * DeliveryNoteForm (Livewire) owns persistence/authorization in its own
 * mount()/save(), same precedent as QuotationForm (there's no
 * QuotationController::store() either).
 *
 * Every transition checks the Delivery Note's current status independently
 * of authorize(), before it — not just inside the policy method. Same
 * reasoning as QuotationController/ProformaInvoiceController: Gate::before
 * grants Director/IT Officer every ability on name alone, so a policy's own
 * FROM-status check never even runs for them.
 *
 * delivery_notes has no voided_reason column (unlike quotations/
 * proforma_invoices) — a deliberate schema difference (CLAUDE.md's schema
 * notes never list one), not an oversight. void()'s reason is captured in
 * the audit log only, which is the authoritative trail for a dispatch
 * record that isn't otherwise displayed back on the document itself.
 */
class DeliveryNoteController extends Controller
{
    /**
     * Page-hosting only, same precedent as Quotation/Pro Forma's index() —
     * App\Livewire\DeliveryNotesIndex owns query-scoping/search/filters.
     */
    public function index(): View
    {
        return view('delivery_notes.index');
    }

    /**
     * Page-hosting only — DeliveryNoteForm::mount() authorizes the create
     * itself. The optional ?proforma_invoice_id= is the Pro Forma show
     * page's "Create Delivery Note" prefill button — resolved and
     * view()-authorized here (not left to the form) so a crafted query
     * string can't be used to harvest another branch's Pro Forma client/
     * line-item details into a prefilled form the requester never actually
     * had view rights to.
     */
    public function create(Request $request): View
    {
        $prefillFrom = null;

        if ($request->filled('proforma_invoice_id')) {
            $prefillFrom = ProformaInvoice::findOrFail($request->query('proforma_invoice_id'));
            $this->authorize('view', $prefillFrom);
        }

        return view('delivery_notes.create', compact('prefillFrom'));
    }

    public function show(DeliveryNote $deliveryNote): View
    {
        $this->authorize('view', $deliveryNote);

        return view('delivery_notes.show', compact('deliveryNote'));
    }

    public function pdf(DeliveryNote $deliveryNote): Response
    {
        $this->authorize('view', $deliveryNote);

        return $this->renderPdf($deliveryNote)->stream("{$deliveryNote->doc_number}.pdf");
    }

    /**
     * Same one-action-does-both pattern as Quotation/Pro Forma's send():
     * flips Draft→Issued AND hands back the PDF as the response, in one
     * request — staff experience "issuing" (the physical handover moment)
     * as one action, not a status flip plus a separate export step.
     */
    public function issued(DeliveryNote $deliveryNote): Response
    {
        $this->ensureStatus($deliveryNote, 'draft');
        $this->authorize('issued', $deliveryNote);

        $this->transition($deliveryNote, 'issued');

        return $this->renderPdf($deliveryNote)->download("{$deliveryNote->doc_number}.pdf");
    }

    public function void(Request $request, DeliveryNote $deliveryNote): RedirectResponse
    {
        $this->ensureNotTerminal($deliveryNote);
        $this->authorize('void', $deliveryNote);

        $validated = $request->validate([
            'reason' => ['required', 'string'],
        ]);

        $this->transition($deliveryNote, 'voided', ['reason' => $validated['reason']]);

        return back();
    }

    private function renderPdf(DeliveryNote $deliveryNote): DomPdf
    {
        // Same company-wide letterhead element as the Quotation/Pro Forma
        // PDFs (PDF & Branding Amendments §2) — both branches' addresses
        // regardless of which branch issued the document.
        $branches = Branch::query()->orderBy('code')->get();

        return Pdf::loadView('pdf.delivery-note', compact('deliveryNote', 'branches'));
    }

    private function ensureStatus(DeliveryNote $deliveryNote, string $expected): void
    {
        abort_if(
            $deliveryNote->status !== $expected,
            403,
            "This action requires status '{$expected}' (currently '{$deliveryNote->status}')."
        );
    }

    private function ensureNotTerminal(DeliveryNote $deliveryNote): void
    {
        abort_if(
            in_array($deliveryNote->status, DeliveryNote::TERMINAL_STATUSES, true),
            403,
            'This Delivery Note is already in a terminal status. Use DocumentReopenService, not this endpoint.'
        );
    }

    /**
     * @param  array<string, mixed>  $extraMeta  Extra audit_log meta only —
     *                                           never model attributes, since (unlike Quotation/ProformaInvoice)
     *                                           there's no voided_reason column to write a void reason into.
     */
    private function transition(DeliveryNote $deliveryNote, string $newStatus, array $extraMeta = []): void
    {
        $oldStatus = $deliveryNote->status;

        $deliveryNote->update(['status' => $newStatus]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $newStatus === 'voided' ? 'voided' : 'status_changed',
            'document_type' => 'delivery_note',
            'document_id' => $deliveryNote->id,
            'meta' => array_filter(['from' => $oldStatus, 'to' => $newStatus, ...$extraMeta]),
        ]);
    }
}
