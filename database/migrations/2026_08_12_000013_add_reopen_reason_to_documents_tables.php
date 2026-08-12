<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backs DocumentReopenService: set only when a Director/IT Officer edits
     * a terminal-status document (voided quotation/delivery note, or a
     * voided/fulfilled proforma) via the Gate::before bypass — distinct from
     * a normal edit, and paired with a 'reopened_{status}' audit_log entry.
     */
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->text('reopen_reason')->nullable()->after('voided_reason');
        });

        Schema::table('proforma_invoices', function (Blueprint $table) {
            $table->text('reopen_reason')->nullable()->after('voided_reason');
        });

        Schema::table('delivery_notes', function (Blueprint $table) {
            $table->text('reopen_reason')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('reopen_reason');
        });

        Schema::table('proforma_invoices', function (Blueprint $table) {
            $table->dropColumn('reopen_reason');
        });

        Schema::table('delivery_notes', function (Blueprint $table) {
            $table->dropColumn('reopen_reason');
        });
    }
};
