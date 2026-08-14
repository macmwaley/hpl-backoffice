<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Local dev only — not a production data-seeding strategy. Gives every role
 * a real, loggable-in account (password: "password", matching the factory
 * default) so the Breeze login flow is actually manually testable, not just
 * covered by feature tests that never touch a real browser session.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // account_name deliberately not set — unused as of PDF & Branding
        // Amendments §7 (see Branch model / config('company.account_label')).
        $cbd = Branch::firstOrCreate(['code' => 'CBD'], [
            'name' => 'CBD Branch',
            'address' => 'JKUAT Towers, Wabera Street - Formerly ICEA Building.',
            'phone' => '+254 790 039732 / 714 185 757 / 768 263 593',
            'paybill' => '145145',
        ]);

        $rivers = Branch::firstOrCreate(['code' => '2RV'], [
            'name' => 'Two Rivers Mall Branch',
            'address' => 'Two Rivers Mall, 2nd Floor',
            'phone' => '+254 768 477834',
            'paybill' => '577108',
        ]);

        User::factory()->director()->create(['name' => 'Zul (Director)', 'email' => 'director@example.com']);
        User::factory()->itOfficer()->create(['name' => 'IT Officer', 'email' => 'it@example.com']);
        User::factory()->branchManager($cbd)->create(['name' => 'CBD Manager', 'email' => 'manager.cbd@example.com']);
        User::factory()->branchManager($rivers)->create(['name' => '2RV Manager', 'email' => 'manager.2rv@example.com']);
        User::factory()->salesStaff($cbd)->create(['name' => 'CBD Sales Staff', 'email' => 'sales.cbd@example.com']);
        User::factory()->storekeeper($cbd)->create(['name' => 'CBD Storekeeper', 'email' => 'storekeeper.cbd@example.com']);
    }
}
