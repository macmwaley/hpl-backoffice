<?php

namespace Database\Factories;

use App\Models\DeliveryNote;
use App\Models\DeliveryNoteLineItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryNoteLineItem>
 */
class DeliveryNoteLineItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'delivery_note_id' => DeliveryNote::factory(),
            'product_id' => null,
            'description' => fake()->words(4, true),
            'quantity_issued' => fake()->numberBetween(1, 5),
        ];
    }
}
