<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->foreignUlid('purchase_order_id')->nullable()->after('supplier_id')
                ->constrained('purchase_orders')->restrictOnDelete();
            $table->index(['purchase_order_id', 'status']);
        });

        Schema::table('goods_received_note_items', function (Blueprint $table) {
            $table->foreignUlid('purchase_order_item_id')->nullable()->after('product_id')
                ->constrained('purchase_order_items')->restrictOnDelete();
            $table->index(['purchase_order_item_id', 'goods_received_note_id'], 'grn_items_po_order_index');
        });
    }

    public function down(): void
    {
        Schema::table('goods_received_note_items', function (Blueprint $table) {
            $table->dropIndex('grn_items_po_order_index');
            $table->dropConstrainedForeignId('purchase_order_item_id');
        });

        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->dropIndex(['purchase_order_id', 'status']);
            $table->dropConstrainedForeignId('purchase_order_id');
        });
    }
};
