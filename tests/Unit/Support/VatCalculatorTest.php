<?php

namespace Tests\Unit\Support;

use App\Support\VatCalculator;
use PHPUnit\Framework\TestCase;

class VatCalculatorTest extends TestCase
{
    public function test_standard_line_splits_vat_correctly(): void
    {
        $result = VatCalculator::forLine(1160.0, 2, vatExempt: false);

        $this->assertSame(1000.0, $result['ex_vat_unit']);
        $this->assertSame(160.0, $result['vat_amount_unit']);
        $this->assertSame(2000.0, $result['line_total_excl_vat']);
        $this->assertSame(320.0, $result['line_total_vat']);
        $this->assertSame(2320.0, $result['line_total_incl_vat']);
    }

    public function test_vat_exempt_line_has_no_vat_split(): void
    {
        $result = VatCalculator::forLine(1160.0, 2, vatExempt: true);

        $this->assertSame(1160.0, $result['ex_vat_unit']);
        $this->assertSame(0.0, $result['vat_amount_unit']);
        $this->assertSame(2320.0, $result['line_total_excl_vat']);
        $this->assertSame(0.0, $result['line_total_vat']);
        $this->assertSame(2320.0, $result['line_total_incl_vat']);
    }

    public function test_document_totals_sum_across_lines(): void
    {
        $totals = VatCalculator::forDocument([
            ['unit_price_incl_vat' => 1160.0, 'quantity' => 2],
            ['unit_price_incl_vat' => 580.0, 'quantity' => 1],
        ], vatExempt: false);

        $this->assertSame(2500.0, $totals['subtotal_excl_vat']);
        $this->assertSame(400.0, $totals['total_vat']);
        $this->assertSame(2900.0, $totals['grand_total_incl_vat']);
    }

    public function test_document_totals_respect_vat_exemption(): void
    {
        $totals = VatCalculator::forDocument([
            ['unit_price_incl_vat' => 1160.0, 'quantity' => 2],
        ], vatExempt: true);

        $this->assertSame(2320.0, $totals['subtotal_excl_vat']);
        $this->assertSame(0.0, $totals['total_vat']);
        $this->assertSame(2320.0, $totals['grand_total_incl_vat']);
    }

    public function test_empty_line_list_totals_to_zero(): void
    {
        $totals = VatCalculator::forDocument([], vatExempt: false);

        $this->assertSame(0.0, $totals['subtotal_excl_vat']);
        $this->assertSame(0.0, $totals['total_vat']);
        $this->assertSame(0.0, $totals['grand_total_incl_vat']);
    }

    /**
     * Regression test for a real rounding-order bug: rounding the ex-VAT
     * unit price to 2dp *before* multiplying by quantity gives 474,137.40
     * here — visibly wrong against the actual historical document
     * (docs/refs/QUOTE-GM18011685_CBK, item 1: unit price incl. VAT 5,000.00,
     * qty 110). The correct figure, 474,137.93, only comes from computing at
     * full precision and rounding once at the end. The earlier version of
     * this test suite used 1160/1.16 = 1000 exactly, which divides evenly
     * and couldn't have caught this — this test uses the real, non-round
     * historical figures specifically so it can't happen again unnoticed.
     */
    public function test_matches_real_historical_quote_gm18011685(): void
    {
        $result = VatCalculator::forLine(5000.0, 110, vatExempt: false);

        $this->assertSame(4310.34, $result['ex_vat_unit']);
        $this->assertSame(689.66, $result['vat_amount_unit']);
        $this->assertSame(474137.93, $result['line_total_excl_vat']);
        $this->assertSame(75862.07, $result['line_total_vat']);
        $this->assertSame(550000.0, $result['line_total_incl_vat']);
    }
}
