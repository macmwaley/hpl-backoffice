<?php

namespace App\Support;

/**
 * PRD §8/§8a, CLAUDE.md "VAT logic": unit prices are entered and stored
 * VAT-inclusive. Ex-VAT price, VAT amount, and line total are derived at
 * read/render time — never stored, so they can't drift if the rate or a
 * price is later corrected. When the parent document is VAT-exempt, the
 * split is skipped entirely: ex-VAT equals the inclusive price, VAT is 0.
 *
 * Shared by the Quotation form, the (future) Pro Forma form, and both PDF
 * templates — one formula, not reimplemented per surface.
 */
class VatCalculator
{
    private const VAT_RATE = 0.16;

    /**
     * Every value here is derived from full-precision intermediates and
     * rounded exactly once, at the point it's returned — never by rounding
     * an intermediate first and then multiplying. Verified against a real
     * historical quote (docs/refs/QUOTE-GM18011685_CBK): unit_price_incl_vat
     * 5000.00 × qty 110 prints ex-VAT unit 4,310.34 and line total (ex-VAT)
     * 474,137.93. Rounding the unit price to 4,310.34 *first* and then
     * multiplying by 110 gives 474,137.40 — visibly wrong against the real
     * document. Only "compute precise, round once" reproduces it exactly.
     *
     * @return array{ex_vat_unit: float, vat_amount_unit: float, line_total_excl_vat: float, line_total_vat: float, line_total_incl_vat: float}
     */
    public static function forLine(float $unitPriceInclVat, int $quantity, bool $vatExempt): array
    {
        $exVatUnitPrecise = $vatExempt
            ? $unitPriceInclVat
            : $unitPriceInclVat / (1 + self::VAT_RATE);

        $vatAmountUnitPrecise = $vatExempt
            ? 0.0
            : $exVatUnitPrecise * self::VAT_RATE;

        return [
            'ex_vat_unit' => round($exVatUnitPrecise, 2),
            'vat_amount_unit' => round($vatAmountUnitPrecise, 2),
            'line_total_excl_vat' => round($exVatUnitPrecise * $quantity, 2),
            'line_total_vat' => round($vatAmountUnitPrecise * $quantity, 2),
            'line_total_incl_vat' => round($unitPriceInclVat * $quantity, 2),
        ];
    }

    /**
     * @param  list<array{unit_price_incl_vat: float, quantity: int}>  $lines
     * @return array{subtotal_excl_vat: float, total_vat: float, grand_total_incl_vat: float}
     */
    public static function forDocument(array $lines, bool $vatExempt): array
    {
        $subtotalExclVat = 0.0;
        $totalVat = 0.0;
        $grandTotalInclVat = 0.0;

        foreach ($lines as $line) {
            $computed = self::forLine((float) $line['unit_price_incl_vat'], (int) $line['quantity'], $vatExempt);

            $subtotalExclVat += $computed['line_total_excl_vat'];
            $totalVat += $computed['line_total_vat'];
            $grandTotalInclVat += $computed['line_total_incl_vat'];
        }

        return [
            'subtotal_excl_vat' => round($subtotalExclVat, 2),
            'total_vat' => round($totalVat, 2),
            'grand_total_incl_vat' => round($grandTotalInclVat, 2),
        ];
    }
}
