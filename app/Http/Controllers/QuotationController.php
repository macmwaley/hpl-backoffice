<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ProformaInvoice;
use App\Models\Quotation;
use App\Services\DocumentNumberService;
use App\Support\VatCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M2 Spec §3/§4/§5 steps 5-7 (status transitions, PDF export, Convert-to-
 * Pro-Forma) plus the M1-cleanup index(). convert() is deliberately the
 * only thing this controller does that touches ProformaInvoice — creating
 * the record and copying line items, nothing more. No
 * ProformaInvoiceController, no Pro Forma show/PDF/status endpoints —
 * that's M3's work, per the spec's own "hand off cleanly rather than
 * blurring into Pro Forma work."
 *
 * Every transition checks the quotation's current status independently of
 * authorize(), before it — not just inside the policy method. Gate::before
 * grants Director/IT Officer every ability on name alone, so a policy's own
 * FROM-status check (e.g. "must be draft", or convert()'s "must be
 * accepted") never even runs for them. Without an independent guard here,
 * they could silently re-trigger a transition on a quotation that's already
 * past it — most seriously, void an already-converted quotation, or convert
 * a quotation that was never accepted. That specific class of problem is
 * what DocumentReopenService exists for; nobody, including Director/IT,
 * gets a silent path around it through this controller.
 */
class QuotationController extends Controller
{
    private const TERMINAL_STATUSES = ['rejected', 'expired', 'voided', 'converted'];

    /**
     * Policy Spec §2 query-scoping, Test Matrix cases #44-46: this is list
     * FILTERING, not single-record authorization — QuotationPolicy::view()
     * gates one record at a time and is irrelevant here. viewAny() just
     * confirms the role is allowed to list at all (true for everyone); which
     * *rows* they see is this match(), not a policy method.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Quotation::class);

        $user = $request->user();

        $quotations = match (true) {
            in_array($user->role, ['director', 'it_officer']) => Quotation::query(),
            $user->role === 'branch_manager' => Quotation::where('branch_id', $user->branch_id),
            default => Quotation::where('created_by', $user->id),
        };

        $quotations = $quotations->with(['client', 'branch', 'creator'])
            ->latest('quote_date')
            ->paginate(20);

        return view('quotations.index', compact('quotations'));
    }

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

    /**
     * M2 Spec step 7, the seam into M3. Creates the ProformaInvoice (and
     * copies line items across) from an accepted Quotation, then transitions
     * the Quotation to 'converted'. is_vat_exempt carries over unchanged —
     * confirmed via test, per the spec's explicit instruction to verify this.
     */
    public function convert(Quotation $quotation): RedirectResponse
    {
        $this->ensureStatus($quotation, 'accepted');
        $this->authorize('convert', [ProformaInvoice::class, $quotation]);

        $proformaInvoice = DB::transaction(function () use ($quotation) {
            $invoiceDate = now();

            $proformaInvoice = ProformaInvoice::create([
                'doc_number' => app(DocumentNumberService::class)->next($quotation->branch, 'PF'),
                'quotation_id' => $quotation->id,
                'branch_id' => $quotation->branch_id,
                'client_id' => $quotation->client_id,
                'created_by' => auth()->id(),
                'invoice_date' => $invoiceDate->toDateString(),
                'validity_days' => $quotation->validity_days,
                'expiration_date' => $invoiceDate->copy()->addDays($quotation->validity_days)->toDateString(),
                'is_vat_exempt' => $quotation->is_vat_exempt,
                'status' => 'draft',
            ]);

            foreach ($quotation->lineItems as $line) {
                $proformaInvoice->lineItems()->create([
                    'product_id' => $line->product_id,
                    'item_no' => $line->item_no,
                    'model' => $line->model,
                    'description' => $line->description,
                    'unit_price_incl_vat' => $line->unit_price_incl_vat,
                    'quantity' => $line->quantity,
                ]);
            }

            $this->transition($quotation, 'converted');

            return $proformaInvoice;
        });

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'created',
            'document_type' => 'proforma_invoice',
            'document_id' => $proformaInvoice->id,
            'meta' => ['source_quotation_id' => $quotation->id],
        ]);

        return redirect()->route('quotations.show', $quotation);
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
