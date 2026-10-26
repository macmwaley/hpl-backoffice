<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ProformaInvoice;
use App\Support\DiscountCalculator;
use App\Support\VatCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Pro Forma lifecycle: view/print (already built) plus the status
 * transitions that complete it — send() (Draft→Sent), fulfilled()
 * (Sent→Fulfilled), void() (any non-terminal→Voided) — mirroring
 * QuotationController's rigor exactly, not a lighter-touch version of it.
 *
 * Every transition checks the Pro Forma's current status independently of
 * authorize(), before it — not just inside the policy method. Gate::before
 * grants Director/IT Officer every ability on name alone, so a policy's own
 * FROM-status check never even runs for them; without ensureStatus()/
 * ensureNotTerminal() here, they could silently re-trigger a transition on
 * a Pro Forma that's already past it (see QuotationController's docblock —
 * this is the exact same bug class, applied proactively here rather than
 * discovered via a live bug report a second time).
 */
class ProformaInvoiceController extends Controller
{
    /**
     * Page-hosting only, same precedent as QuotationController::index() —
     * the query-scoping, search, and filters live in
     * App\Livewire\ProformaInvoicesIndex, which needs live wire:model
     * bindings for search-as-you-type without a full page reload.
     */
    public function index(): View
    {
        return view('proforma_invoices.index');
    }

    public function show(ProformaInvoice $proformaInvoice): View
    {
        $this->authorize('view', $proformaInvoice);

        return view('proforma_invoices.show', compact('proformaInvoice'));
    }

    public function pdf(ProformaInvoice $proformaInvoice): Response
    {
        $this->authorize('view', $proformaInvoice);

        return $this->renderPdf($proformaInvoice)->stream("{$proformaInvoice->doc_number}.pdf");
    }

    /**
     * Same one-action-does-both pattern as QuotationController::send():
     * flips Draft→Sent AND hands back the PDF as the response, in one
     * request — staff experience "sending" as one action, not a status
     * flip plus a separate export step.
     */
    public function send(ProformaInvoice $proformaInvoice): Response
    {
        $this->ensureStatus($proformaInvoice, 'draft');
        $this->authorize('send', $proformaInvoice);

        $this->transition($proformaInvoice, 'sent');

        return $this->renderPdf($proformaInvoice)->download("{$proformaInvoice->doc_number}.pdf");
    }

    public function fulfilled(ProformaInvoice $proformaInvoice): RedirectResponse
    {
        $this->ensureStatus($proformaInvoice, 'sent');
        $this->authorize('fulfilled', $proformaInvoice);

        $this->transition($proformaInvoice, 'fulfilled');

        return back();
    }

    public function void(Request $request, ProformaInvoice $proformaInvoice): RedirectResponse
    {
        $this->ensureNotTerminal($proformaInvoice);
        $this->authorize('void', $proformaInvoice);

        $validated = $request->validate([
            'reason' => ['required', 'string'],
        ]);

        $this->transition($proformaInvoice, 'voided', ['voided_reason' => $validated['reason']]);

        return back();
    }

    private function renderPdf(ProformaInvoice $proformaInvoice): DomPdf
    {
        $lines = $proformaInvoice->lineItems->map(function ($line) use ($proformaInvoice) {
            $effectivePrice = DiscountCalculator::applyToUnitPrice(
                (float) $line->unit_price_incl_vat,
                $line->discount_type,
                $line->discount_value !== null ? (float) $line->discount_value : null
            );

            return [
                'model' => $line->model,
                'description' => $line->description,
                'image_path' => $line->image_path,
                'quantity' => $line->quantity,
                'unit_price_incl_vat' => $effectivePrice,
                'discount_type' => $line->discount_type,
                'discount_value' => $line->discount_value !== null ? (float) $line->discount_value : null,
                ...VatCalculator::forLine($effectivePrice, $line->quantity, $proformaInvoice->is_vat_exempt),
            ];
        });

        $totals = VatCalculator::forDocument(
            $proformaInvoice->lineItems->map(fn ($line) => [
                'unit_price_incl_vat' => DiscountCalculator::applyToUnitPrice(
                    (float) $line->unit_price_incl_vat,
                    $line->discount_type,
                    $line->discount_value !== null ? (float) $line->discount_value : null
                ),
                'quantity' => $line->quantity,
            ])->all(),
            $proformaInvoice->is_vat_exempt
        );

        // Same company-wide letterhead element as the Quotation PDF (PDF &
        // Branding Amendments §2) — both branches' addresses regardless of
        // which branch issued the document.
        $branches = Branch::query()->orderBy('code')->get();
        $showImages = $lines->contains(fn ($line) => ! empty($line['image_path']));

        return Pdf::loadView('pdf.proforma', compact('proformaInvoice', 'lines', 'totals', 'branches', 'showImages'));
    }

    private function ensureStatus(ProformaInvoice $proformaInvoice, string $expected): void
    {
        abort_if(
            $proformaInvoice->status !== $expected,
            403,
            "This action requires status '{$expected}' (currently '{$proformaInvoice->status}')."
        );
    }

    private function ensureNotTerminal(ProformaInvoice $proformaInvoice): void
    {
        abort_if(
            in_array($proformaInvoice->status, ProformaInvoice::TERMINAL_STATUSES, true),
            403,
            'This Pro Forma is already in a terminal status. Use DocumentReopenService, not this endpoint.'
        );
    }

    /**
     * @param  array<string, mixed>  $extraAttributes
     */
    private function transition(ProformaInvoice $proformaInvoice, string $newStatus, array $extraAttributes = []): void
    {
        $oldStatus = $proformaInvoice->status;

        $proformaInvoice->update(['status' => $newStatus, ...$extraAttributes]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $newStatus === 'voided' ? 'voided' : 'status_changed',
            'document_type' => 'proforma_invoice',
            'document_id' => $proformaInvoice->id,
            'meta' => array_filter([
                'from' => $oldStatus,
                'to' => $newStatus,
                'reason' => $extraAttributes['voided_reason'] ?? null,
            ]),
        ]);
    }
}
