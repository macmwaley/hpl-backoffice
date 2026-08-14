<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Form Fixes & Discounts §3. Per-line-item only, deliberately — a
     * document-level (whole-quote) discount is a known future addition,
     * not built now. Nothing here blocks adding it later as separate
     * columns on quotations/proforma_invoices; this doesn't try to
     * anticipate that shape.
     *
     * discount_type null means no discount on the line — discount_value is
     * only meaningful paired with a type (percentage: the number itself,
     * e.g. 10 for 10%; fixed: a flat KES amount off, e.g. 500.00).
     */
    public function up(): void
    {
        Schema::table('quotation_line_items', function (Blueprint $table) {
            $table->enum('discount_type', ['percentage', 'fixed'])->nullable()->after('unit_price_incl_vat');
            $table->decimal('discount_value', 12, 2)->nullable()->after('discount_type');
        });

        Schema::table('proforma_line_items', function (Blueprint $table) {
            $table->enum('discount_type', ['percentage', 'fixed'])->nullable()->after('unit_price_incl_vat');
            $table->decimal('discount_value', 12, 2)->nullable()->after('discount_type');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_line_items', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value']);
        });

        Schema::table('proforma_line_items', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value']);
        });
    }
};
