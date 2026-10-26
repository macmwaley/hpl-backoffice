<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_line_items', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('description');
        });

        Schema::table('proforma_line_items', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_line_items', fn (Blueprint $table) => $table->dropColumn('image_path'));
        Schema::table('proforma_line_items', fn (Blueprint $table) => $table->dropColumn('image_path'));
    }
};
