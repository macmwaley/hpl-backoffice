<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_line_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()
                ->constrained('products')->nullOnDelete(); // null = custom/special-order line
            $table->unsignedSmallInteger('item_no'); // display order
            $table->string('model')->nullable();
            $table->string('description');
            $table->decimal('unit_price_incl_vat', 12, 2); // source of truth; ex-VAT/VAT/total computed at render time
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_line_items');
    }
};
