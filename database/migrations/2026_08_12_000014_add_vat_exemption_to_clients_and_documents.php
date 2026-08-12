<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PRD §8a / M2 Spec §1a: some clients (e.g. NGOs under tax withholding)
     * get VAT-free pricing. clients.tax_exempt pre-fills is_vat_exempt on new
     * documents for that client; staff can override per document. The flag
     * carries over from Quotation to Pro Forma on conversion.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('tax_exempt')->default(false)->after('pin');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->boolean('is_vat_exempt')->default(false)->after('quote_date');
        });

        Schema::table('proforma_invoices', function (Blueprint $table) {
            $table->boolean('is_vat_exempt')->default(false)->after('expiration_date');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('tax_exempt');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('is_vat_exempt');
        });

        Schema::table('proforma_invoices', function (Blueprint $table) {
            $table->dropColumn('is_vat_exempt');
        });
    }
};
