<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proforma_line_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('proforma_invoice_id')->constrained('proforma_invoices')->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()
                ->constrained('products')->nullOnDelete();
            $table->unsignedSmallInteger('item_no');
            $table->string('model')->nullable();
            $table->string('description');
            $table->decimal('unit_price_incl_vat', 12, 2);
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proforma_line_items');
    }
};
