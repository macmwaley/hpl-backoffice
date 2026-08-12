<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\DocumentSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSequence>
 */
class DocumentSequenceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'doc_type' => 'QT',
            'period' => now()->format('my'),
            'last_sequence' => 0,
        ];
    }
}
