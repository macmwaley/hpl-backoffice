<?php

namespace Database\Factories;

use App\Models\Quotation;
use App\Models\QuotationLineItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuotationLineItem>
 */
class QuotationLineItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quotation_id' => Quotation::factory(),
            'product_id' => null,
            'item_no' => 1,
            'model' => null,
            'description' => fake()->words(4, true),
            'unit_price_incl_vat' => fake()->randomFloat(2, 1000, 50000),
            'discount_type' => null,
            'discount_value' => null,
            'quantity' => fake()->numberBetween(1, 5),
        ];
    }
}
