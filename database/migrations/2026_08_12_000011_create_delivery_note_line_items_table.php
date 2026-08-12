<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_note_line_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_note_id')->constrained('delivery_notes')->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()
                ->constrained('products')->nullOnDelete();
            $table->string('description');
            $table->unsignedInteger('quantity_issued');
            $table->timestamps();
            // No unit price: Delivery Note is a dispatch record, not a commercial
            // document. No stock reconciliation in Phase 1 (PRD §11).
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_note_line_items');
    }
};
