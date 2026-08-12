<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Quotation;
use App\Support\VatCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M2 Spec §3/§4/§5 step 5: status-transition endpoints. convert() (the seam
 * into Pro Forma / M3) is explicitly step 7, not this one. No index() here
 * either: not part of step 5's scope, and the Policy Spec's query-scoping
 * rules for it belong with whatever later step builds the dashboard/listing
 * views.
 *
 * Every transition checks the quotation's current status independently of
 * authorize(), before it — not just inside the policy method. Gate::before
 * grants Director/IT Officer every ability on name alone, so a policy's own
 * FROM-status check (e.g. "must be draft") never even runs for them. Without
 * an independent guard here, they could silently re-trigger a transition on
 * a quotation that's already past it — most seriously, void an already-
 * converted quotation that may already have a live Pro Forma. That specific
 * class of problem is what DocumentReopenService exists for; nobody,
 * including Director/IT, gets a silent path around it through this controller.
 */
class QuotationController extends Controller
{
    private const TERMINAL_STATUSES = ['rejected', 'expired', 'voided', 'converted'];

    public function show(Quotation $quotation): View
    {
        $this->authorize('view', $quotation);

        return view('quotations.show', compact('quotation'));
    }

    /**
     * M2 Spec §3: "draft → sent, triggered by the PDF export/share action,
     * not a separate manual toggle — staff think of 'sending it', not
     * 'marking as sent'." So this both flips the status AND hands back the
     * actual PDF as the response, in one request — not a redirect plus a
     * separate link the way accept/reject/void are. See pdf() below for the
     * any-status preview/re-download endpoint.
     */
    public function send(Quotation $quotation): Response
    {
        $this->ensureStatus($quotation, 'draft');
        $this->authorize('send', $quotation);

        $this->transition($quotation, 'sent');

        return $this->renderPdf($quotation)->download("{$quotation->doc_number}.pdf");
    }

    /**
     * Any-status preview/re-download — unlike send() above, this never
     * transitions status, just renders whatever the document currently is.
     */
    public function pdf(Quotation $quotation): Response
    {
        $this->authorize('view', $quotation);

        return $this->renderPdf($quotation)->stream("{$quotation->doc_number}.pdf");
    }

    private function renderPdf(Quotation $quotation): DomPdf
    {
        $lines = $quotation->lineItems->map(fn ($line) => [
            'model' => $line->model,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price_incl_vat' => (float) $line->unit_price_incl_vat,
            ...VatCalculator::forLine((float) $line->unit_price_incl_vat, $line->quantity, $quotation->is_vat_exempt),
        ]);

        $totals = VatCalculator::forDocument(
            $quotation->lineItems->map(fn ($line) => [
                'unit_price_incl_vat' => (float) $line->unit_price_incl_vat,
                'quantity' => $line->quantity,
            ])->all(),
            $quotation->is_vat_exempt
        );

        return Pdf::loadView('pdf.quotation', compact('quotation', 'lines', 'totals'));
    }

    public function accept(Quotation $quotation): RedirectResponse
    {
        $this->ensureStatus($quotation, 'sent');
        $this->authorize('accept', $quotation);

        $this->transition($quotation, 'accepted');

        return back();
    }

    public function reject(Quotation $quotation): RedirectResponse
    {
        $this->ensureStatus($quotation, 'sent');
        $this->authorize('reject', $quotation);

        $this->transition($quotation, 'rejected');

        return back();
    }

    public function void(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->ensureNotTerminal($quotation);
        $this->authorize('void', $quotation);

        $validated = $request->validate([
            'reason' => ['required', 'string'],
        ]);

        $this->transition($quotation, 'voided', ['voided_reason' => $validated['reason']]);

        return back();
    }

    private function ensureStatus(Quotation $quotation, string $expected): void
    {
        abort_if(
            $quotation->status !== $expected,
            403,
            "This action requires status '{$expected}' (currently '{$quotation->status}')."
        );
    }

    private function ensureNotTerminal(Quotation $quotation): void
    {
        abort_if(
            in_array($quotation->status, self::TERMINAL_STATUSES, true),
            403,
            'This quotation is already in a terminal status. Use DocumentReopenService, not this endpoint.'
        );
    }

    /**
     * @param  array<string, mixed>  $extraAttributes
     */
    private function transition(Quotation $quotation, string $newStatus, array $extraAttributes = []): void
    {
        $oldStatus = $quotation->status;

        $quotation->update(['status' => $newStatus, ...$extraAttributes]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $newStatus === 'voided' ? 'voided' : 'status_changed',
            'document_type' => 'quotation',
            'document_id' => $quotation->id,
            'meta' => array_filter([
                'from' => $oldStatus,
                'to' => $newStatus,
                'reason' => $extraAttributes['voided_reason'] ?? null,
            ]),
        ]);
    }
}
