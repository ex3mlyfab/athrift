<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('line_number');
            $table->text('description');
            $table->string('sku', 100)->nullable();
            $table->string('uom', 100)->nullable();
            $table->json('product_snapshot')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 20, 4);
            $table->decimal('tax_rate', 9, 4)->default(0);
            $table->boolean('tax_recoverable')->default(true);
            $table->decimal('line_subtotal', 20, 4);
            $table->decimal('tax_amount', 20, 4)->default(0);
            $table->decimal('nonrecoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('freight_amount', 20, 4)->default(0);
            $table->decimal('landed_cost', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->string('match_status', 30)->nullable();
            $table->decimal('variance_amount', 20, 4)->default(0);
            $table->json('variance_details')->nullable();
            $table->timestamps();

            $table->unique(['invoice_id', 'line_number']);
            $table->index(['product_id', 'invoice_id']);
        });

        Schema::create('invoice_grn_allocations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_item_id')->constrained('invoice_items')->cascadeOnDelete();
            $table->foreignUlid('goods_received_note_item_id')->constrained('goods_received_note_items')->restrictOnDelete();
            $table->foreignUlid('goods_received_note_id')->constrained('goods_received_notes')->restrictOnDelete();
            $table->foreignUlid('purchase_order_id')->nullable()->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignUlid('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->restrictOnDelete();
            $table->unsignedInteger('allocated_quantity');
            $table->decimal('unit_cost', 20, 4);
            $table->decimal('tax_rate', 9, 4)->default(0);
            $table->decimal('allocated_subtotal', 20, 4)->default(0);
            $table->decimal('allocated_tax', 20, 4)->default(0);
            $table->decimal('allocated_nonrecoverable_tax', 20, 4)->default(0);
            $table->decimal('allocated_freight', 20, 4)->default(0);
            $table->decimal('matched_amount', 20, 4)->default(0);
            $table->timestamps();

            $table->unique(['invoice_item_id', 'goods_received_note_item_id'], 'invoice_item_grn_line_unique');
            $table->index(['goods_received_note_item_id', 'invoice_item_id'], 'invoice_allocations_grn_item_index');
            $table->index(['goods_received_note_id', 'purchase_order_id'], 'invoice_allocations_grn_order_index');
        });

        Schema::create('supplier_invoice_payables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignUlid('supplier_payable_id')->constrained('supplier_payables')->restrictOnDelete();
            $table->decimal('matched_amount', 20, 4);
            $table->decimal('allocated_amount', 20, 4);
            $table->decimal('variance_amount', 20, 4);
            $table->timestamps();

            $table->unique(['invoice_id', 'supplier_payable_id'], 'supplier_invoice_payable_unique');
            $table->index(['supplier_payable_id', 'invoice_id'], 'supplier_invoice_payables_payable_index');
        });

        Schema::create('invoice_attachments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignUlid('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('disk', 40);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->timestamps();

            $table->index(['invoice_id', 'created_at'], 'invoice_attachments_invoice_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_attachments');
        Schema::dropIfExists('supplier_invoice_payables');
        Schema::dropIfExists('invoice_grn_allocations');
        Schema::dropIfExists('invoice_items');
    }
};
