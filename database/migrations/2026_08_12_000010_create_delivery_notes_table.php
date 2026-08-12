<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('doc_number')->unique(); // HWP-{branch}-DN-{seq}-{MMYY}
            $table->foreignUuid('proforma_invoice_id')->nullable()
                ->constrained('proforma_invoices')->nullOnDelete(); // optional traceability link (PRD §6a)
            $table->foreignUuid('branch_id')->constrained('branches');
            $table->foreignUuid('client_id')->constrained('clients');
            $table->foreignUuid('issued_by')->constrained('users');
            $table->string('received_by_name')->nullable(); // printed signature field
            $table->date('issue_date');
            $table->enum('status', ['draft', 'issued', 'voided'])->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_notes');
    }
};
