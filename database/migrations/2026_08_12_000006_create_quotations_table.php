<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('doc_number')->unique(); // HWP-{branch}-QT-{seq}-{MMYY}
            $table->foreignUuid('branch_id')->constrained('branches');
            $table->foreignUuid('client_id')->constrained('clients');
            $table->foreignUuid('created_by')->constrained('users');
            $table->unsignedSmallInteger('validity_days')->default(7);
            $table->date('quote_date');
            $table->enum('status', [
                'draft', 'sent', 'accepted', 'converted',
                'rejected', 'expired', 'voided',
            ])->default('draft');
            $table->text('voided_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
