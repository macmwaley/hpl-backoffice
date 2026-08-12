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
     * @return array{ex_vat_unit: float, vat_amount_unit: float, line_total_excl_vat: float, line_total_vat: float, line_total_incl_vat: float}
     */
    public static function forLine(float $unitPriceInclVat, int $quantity, bool $vatExempt): array
    {
        $exVatUnit = $vatExempt
            ? $unitPriceInclVat
            : round($unitPriceInclVat / (1 + self::VAT_RATE), 2);

        $vatAmountUnit = $vatExempt
            ? 0.0
            : round($exVatUnit * self::VAT_RATE, 2);

        return [
            'ex_vat_unit' => $exVatUnit,
            'vat_amount_unit' => $vatAmountUnit,
            'line_total_excl_vat' => round($exVatUnit * $quantity, 2),
            'line_total_vat' => round($vatAmountUnit * $quantity, 2),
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
