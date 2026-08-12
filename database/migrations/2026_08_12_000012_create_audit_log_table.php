<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('action'); // e.g. created, status_changed, voided
            $table->enum('document_type', [
                'quotation', 'proforma_invoice', 'delivery_note', 'product', 'user',
            ]);
            // Log-only reference, not an FK relationship (target table varies by
            // document_type) — this is the one deliberate exception to the
            // "no polymorphism" rule, since it's an audit trail, not query-critical data.
            $table->uuid('document_id');
            $table->json('meta')->nullable(); // e.g. old/new status
            $table->timestamp('created_at')->useCurrent();

            $table->index(['document_type', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
