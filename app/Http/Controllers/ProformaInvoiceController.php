<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ProformaInvoice;
use App\Support\DiscountCalculator;
use App\Support\VatCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Minimal Pro Forma slice: view + print only, mirroring
 * QuotationController::show()/pdf()/renderPdf() exactly — same policy
 * gating (ProformaInvoicePolicy::view()) and the same VAT/discount/totals
 * pipeline, just against ProformaInvoice/proforma_line_items instead of
 * Quotation. Deliberately no status-transition endpoints and no index yet
 * — tonight's gap is that a converted Quotation has no way to actually be
 * seen or shared; the rest of M3 (Sent/Fulfilled/Void) comes later.
 */
class ProformaInvoiceController extends Controller
{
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

        return Pdf::loadView('pdf.proforma', compact('proformaInvoice', 'lines', 'totals', 'branches'));
    }
}
