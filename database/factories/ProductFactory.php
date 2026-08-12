<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'brand' => fake()->randomElement(['Samsung', 'LG']),
            'model' => strtoupper(fake()->bothify('??-####')),
            'category' => fake()->word(),
            'unit_price' => fake()->randomFloat(2, 1000, 200000),
            'is_service' => false,
            'active' => true,
            'source' => 'manual',
            'created_by' => null,
        ];
    }
}
