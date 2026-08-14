<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ProformaInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProformaInvoice>
 */
class ProformaInvoiceFactory extends Factory
{
    public function definition(): array
    {
        $invoiceDate = now();
        $validityDays = 7;

        return [
            'doc_number' => 'HWP-'.fake()->unique()->numerify('TEST-PF-####'),
            'quotation_id' => null,
            'branch_id' => Branch::factory(),
            'client_id' => Client::factory(),
            'care_of' => null,
            'created_by' => User::factory(),
            'invoice_date' => $invoiceDate->toDateString(),
            'validity_days' => $validityDays,
            'expiration_date' => $invoiceDate->copy()->addDays($validityDays)->toDateString(),
            'is_vat_exempt' => false,
            'status' => 'draft',
            'voided_reason' => null,
            'terms' => null,
        ];
    }
}
