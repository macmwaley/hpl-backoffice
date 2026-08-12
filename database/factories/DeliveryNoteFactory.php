<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryNote>
 */
class DeliveryNoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'doc_number' => 'HWP-'.fake()->unique()->numerify('TEST-DN-####'),
            'proforma_invoice_id' => null,
            'branch_id' => Branch::factory(),
            'client_id' => Client::factory(),
            'issued_by' => User::factory(),
            'received_by_name' => fake()->name(),
            'issue_date' => now()->toDateString(),
            'status' => 'draft',
        ];
    }
}
