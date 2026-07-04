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
        Schema::create('product_batches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('product_id');
            $table->ulid('supplier_id')->nullable();
            $table->ulid('store_id')->nullable();
            $table->string('batch_number')->nullable();
            $table->integer('quantity_received');
            $table->integer('quantity_current');
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('unit_price', 15, 4)->nullable(); // Overrides product price if needed
            $table->date('expiry_date')->nullable();
            $table->string('status')->default('available'); // available, depleted, expired
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->nullOnDelete();
            $table->foreign('store_id')->references('id')->on('stores')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_batches');
    }
};
