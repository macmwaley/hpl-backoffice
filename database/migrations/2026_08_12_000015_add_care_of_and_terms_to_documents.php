<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PDF & Branding Amendments §3/§6.
     * - care_of: an optional per-document contact person for a corporate
     *   client — belongs on the document, not the client record, since the
     *   contact person can differ per quote/invoice.
     * - terms: staff-editable free text (e.g. ad hoc bank transfer/RTGS
     *   details added per client request), pre-filled with a sensible
     *   default computed in the form, not the database.
     * Both carry over from Quotation to Pro Forma on conversion, same as
     * is_vat_exempt.
     */
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('care_of')->nullable()->after('client_id');
            $table->text('terms')->nullable()->after('voided_reason');
        });

        Schema::table('proforma_invoices', function (Blueprint $table) {
            $table->string('care_of')->nullable()->after('client_id');
            $table->text('terms')->nullable()->after('voided_reason');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn(['care_of', 'terms']);
        });

        Schema::table('proforma_invoices', function (Blueprint $table) {
            $table->dropColumn(['care_of', 'terms']);
        });
    }
};
