<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'doc_number' => 'HWP-'.fake()->unique()->numerify('TEST-####'),
            'branch_id' => Branch::factory(),
            'client_id' => Client::factory(),
            'care_of' => null,
            'created_by' => User::factory(),
            'validity_days' => 7,
            'quote_date' => now()->toDateString(),
            'is_vat_exempt' => false,
            'status' => 'draft',
            'voided_reason' => null,
            'terms' => null,
        ];
    }
}
