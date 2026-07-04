<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignUlid('category_id')->nullable()->after('id')->constrained('product_categories')->nullOnDelete();
            $table->foreignUlid('unit_of_measure_id')->nullable()->after('category_id')->constrained('unit_of_measures')->nullOnDelete();
            $table->string('sku')->nullable()->unique()->after('unit_of_measure_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropForeign(['unit_of_measure_id']);
            $table->dropColumn(['category_id', 'unit_of_measure_id', 'sku']);
        });
    }
};
