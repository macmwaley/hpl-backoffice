<?php

namespace Tests\Unit\Support;

use App\Support\DiscountCalculator;
use App\Support\VatCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Form Fixes & Discounts §3: explicit tests for discount + VAT-exempt
 * interacting on the same line — the spec's own words, "the case most
 * likely to have a subtle bug." Exercises the full intended pipeline:
 * DiscountCalculator::applyToUnitPrice() first, its result fed into
 * VatCalculator::forLine() unchanged — proving the composition, not just
 * each piece in isolation (already covered by DiscountCalculatorTest and
 * VatCalculatorTest respectively).
 */
class DiscountVatCompositionTest extends TestCase
{
    public function test_percentage_discount_on_a_non_exempt_line(): void
    {
        // 5,000.00 - 10% = 4,500.00, then the normal VAT split runs on that.
        $effectivePrice = DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 10.0);
        $result = VatCalculator::forLine($effectivePrice, 1, vatExempt: false);

        $this->assertSame(4500.0, $effectivePrice);
        $this->assertSame(3879.31, $result['ex_vat_unit']);
        $this->assertSame(620.69, $result['vat_amount_unit']);
        $this->assertSame(4500.0, $result['line_total_incl_vat']);
    }

    public function test_fixed_discount_on_a_non_exempt_line(): void
    {
        // 5,000.00 - 500 flat = 4,500.00, then the normal VAT split runs on that.
        $effectivePrice = DiscountCalculator::applyToUnitPrice(5000.0, 'fixed', 500.0);
        $result = VatCalculator::forLine($effectivePrice, 1, vatExempt: false);

        $this->assertSame(4500.0, $effectivePrice);
        $this->assertSame(3879.31, $result['ex_vat_unit']);
        $this->assertSame(4500.0, $result['line_total_incl_vat']);
    }

    /**
     * The combination the spec specifically flags as highest-risk: discount
     * AND exemption on the same line. Discount runs first (5,000 -> 4,500,
     * treated as the new VAT-inclusive price), THEN the exemption logic
     * (PDF & Branding Amendments §4) runs on THAT — an exempt client pays
     * the ex-VAT-derived price of the *discounted* figure (4,500 / 1.16 =
     * 3,879.31), not the discounted price charged directly (4,500, which
     * would silently skip stripping VAT off it) and not the ex-VAT price
     * of the *original* undiscounted figure.
     */
    public function test_percentage_discount_combined_with_vat_exemption(): void
    {
        $effectivePrice = DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 10.0);
        $result = VatCalculator::forLine($effectivePrice, 1, vatExempt: true);

        $this->assertSame(4500.0, $effectivePrice);
        $this->assertSame(3879.31, $result['ex_vat_unit']);
        $this->assertSame(0.0, $result['vat_amount_unit']);
        $this->assertSame(3879.31, $result['line_total_incl_vat']);
    }

    public function test_fixed_discount_combined_with_vat_exemption(): void
    {
        $effectivePrice = DiscountCalculator::applyToUnitPrice(5000.0, 'fixed', 500.0);
        $result = VatCalculator::forLine($effectivePrice, 1, vatExempt: true);

        $this->assertSame(4500.0, $effectivePrice);
        $this->assertSame(3879.31, $result['ex_vat_unit']);
        $this->assertSame(0.0, $result['vat_amount_unit']);
        $this->assertSame(3879.31, $result['line_total_incl_vat']);
    }

    /**
     * A discount large enough that, combined with quantity, still round-trips
     * correctly through the same full-precision-then-round-once discipline
     * VatCalculator already applies (see VatCalculatorTest's historical
     * regression test) — proves discount doesn't reintroduce that class of bug.
     */
    public function test_discount_composes_correctly_with_quantity_and_precision(): void
    {
        // 5,000.00 - 10% = 4,500.00 per unit, x 110 units.
        $effectivePrice = DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 10.0);
        $result = VatCalculator::forLine($effectivePrice, 110, vatExempt: false);

        $this->assertSame(4500.0, $effectivePrice);
        $this->assertSame(495000.0, $result['line_total_incl_vat']);
        // ex-VAT unit at full precision (4500/1.16 = 3879.310344...), rounded once.
        $this->assertSame(3879.31, $result['ex_vat_unit']);
        $this->assertSame(426724.14, $result['line_total_excl_vat']);
    }
}
