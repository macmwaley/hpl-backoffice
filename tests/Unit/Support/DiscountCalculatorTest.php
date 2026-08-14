<?php

namespace Tests\Unit\Support;

use App\Support\DiscountCalculator;
use PHPUnit\Framework\TestCase;

class DiscountCalculatorTest extends TestCase
{
    public function test_no_discount_type_returns_price_unchanged(): void
    {
        $this->assertSame(5000.0, DiscountCalculator::applyToUnitPrice(5000.0, null, null));
    }

    public function test_no_discount_value_returns_price_unchanged_even_with_a_type(): void
    {
        $this->assertSame(5000.0, DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', null));
    }

    public function test_percentage_discount(): void
    {
        $this->assertSame(4500.0, DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 10.0));
    }

    public function test_fixed_discount(): void
    {
        $this->assertSame(4500.0, DiscountCalculator::applyToUnitPrice(5000.0, 'fixed', 500.0));
    }

    public function test_fixed_discount_larger_than_price_is_floored_at_zero(): void
    {
        $this->assertSame(0.0, DiscountCalculator::applyToUnitPrice(500.0, 'fixed', 1000.0));
    }

    public function test_percentage_discount_of_exactly_100_is_zero(): void
    {
        $this->assertSame(0.0, DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 100.0));
    }

    /**
     * Defensive addition beyond the spec's literal pseudocode (which only
     * floors the fixed branch) — a >100% discount must not produce a
     * negative charged price, even though form validation should also
     * prevent this from ever being submitted.
     */
    public function test_percentage_discount_over_100_is_floored_at_zero_not_negative(): void
    {
        $this->assertSame(0.0, DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 150.0));
    }

    public function test_zero_value_discount_is_a_no_op(): void
    {
        $this->assertSame(5000.0, DiscountCalculator::applyToUnitPrice(5000.0, 'percentage', 0.0));
        $this->assertSame(5000.0, DiscountCalculator::applyToUnitPrice(5000.0, 'fixed', 0.0));
    }
}
