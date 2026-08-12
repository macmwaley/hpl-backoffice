<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dedicated counter table for numbering (HWP-{branch}-{type}-{seq}-{MMYY}).
        // Increment atomically per branch+doc_type+period to avoid two staff
        // getting the same document number, and to make the monthly reset trivial.
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->enum('doc_type', ['QT', 'PF', 'DN']);
            $table->string('period', 4); // MMYY, e.g. 0626
            $table->unsignedInteger('last_sequence')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'doc_type', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
