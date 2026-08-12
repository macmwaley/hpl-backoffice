<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'type' => 'individual',
            'pin' => null,
            'tax_exempt' => false,
            'phone' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'address' => fake()->address(),
        ];
    }

    public function corporate(): static
    {
        return $this->state(fn () => [
            'name' => fake()->company(),
            'type' => 'corporate',
            'pin' => strtoupper(fake()->bothify('P#########?')),
        ]);
    }
}
