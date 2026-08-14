<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

/**
 * Quotations Index round §3: one reusable mapping, not hardcoded per page —
 * these pin the exact status => color pairs since Pro Forma/Delivery Note
 * indexes (M3/M4) will depend on this same component, per the round's spec.
 */
class StatusBadgeTest extends TestCase
{
    public function test_known_statuses_map_to_their_documented_colors(): void
    {
        $cases = [
            'draft' => 'bg-gray-100',
            'sent' => 'bg-blue-100',
            'accepted' => 'bg-green-100',
            'converted' => 'bg-purple-100',
            'rejected' => 'bg-red-100',
            'expired' => 'bg-amber-100',
            'voided' => 'bg-red-100',
            'fulfilled' => 'bg-teal-100',
            'issued' => 'bg-blue-100',
        ];

        foreach ($cases as $status => $expectedClass) {
            $html = $this->blade('<x-status-badge :status="$status" />', ['status' => $status]);

            $this->assertStringContainsString($expectedClass, $html, "status '{$status}' should map to '{$expectedClass}'");
            // Capitalization is CSS-only (`capitalize`), the text node itself is lowercase.
            $this->assertStringContainsString($status, $html);
        }
    }

    public function test_an_unknown_status_falls_back_to_a_neutral_color_instead_of_breaking(): void
    {
        $html = $this->blade('<x-status-badge :status="$status" />', ['status' => 'some_future_status']);

        $this->assertStringContainsString('bg-gray-100', $html);
    }
}
