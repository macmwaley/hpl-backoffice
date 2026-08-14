<?php

namespace App\Support;

/**
 * Form Fixes & Discounts §3: applies a per-line discount to the VAT-inclusive
 * unit price BEFORE the VAT split (or VAT-exemption logic) runs — the
 * discounted price is what VatCalculator::forLine() receives, unchanged
 * from its own perspective. This composes correctly with exemption without
 * any special-casing: a discounted, exempt line just runs the discount
 * first, then the existing exemption math on the result.
 */
class DiscountCalculator
{
    /**
     * Both branches are floored at 0 — a fixed discount larger than the
     * price, or a percentage discount over 100%, must not produce a
     * negative charged amount. The spec's own pseudocode only floors the
     * fixed branch explicitly; flooring percentage too is a deliberate,
     * defensive addition here (validation should also cap percentage at
     * 100 at the form layer — this is the last line of defense, not the only one).
     */
    public static function applyToUnitPrice(float $unitPriceInclVat, ?string $discountType, ?float $discountValue): float
    {
        if ($discountType === null || $discountValue === null) {
            return $unitPriceInclVat;
        }

        return match ($discountType) {
            'percentage' => max(0.0, $unitPriceInclVat * (1 - $discountValue / 100)),
            'fixed' => max(0.0, $unitPriceInclVat - $discountValue),
            default => $unitPriceInclVat,
        };
    }
}
