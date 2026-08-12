<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proforma_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('doc_number')->unique(); // HWP-{branch}-PF-{seq}-{MMYY}
            $table->foreignUuid('quotation_id')->nullable()
                ->constrained('quotations')->nullOnDelete(); // null if created directly, not converted
            $table->foreignUuid('branch_id')->constrained('branches');
            $table->foreignUuid('client_id')->constrained('clients');
            $table->foreignUuid('created_by')->constrained('users');
            $table->date('invoice_date');
            $table->unsignedSmallInteger('validity_days');
            $table->date('expiration_date'); // computed on save: invoice_date + validity_days
            $table->enum('status', [
                'draft', 'sent', 'expired', 'voided', 'fulfilled',
            ])->default('draft');
            $table->text('voided_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proforma_invoices');
    }
};
