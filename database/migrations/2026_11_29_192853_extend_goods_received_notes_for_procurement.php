<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->foreignUlid('journal_entry_id')->nullable()->after('confirmed_by_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('reversal_journal_entry_id')->nullable()->after('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable()->after('confirmed_by_id');
            $table->foreignUlid('cancelled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignUlid('reversed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(0);
            $table->json('supplier_snapshot')->nullable();
            $table->json('store_snapshot')->nullable();
            $table->decimal('subtotal', 20, 4)->default(0);
            $table->decimal('tax_total', 20, 4)->default(0);
            $table->decimal('freight_amount', 20, 4)->default(0);
            $table->decimal('nonrecoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('additional_nonrecoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('landed_cost_total', 20, 4)->default(0);
            $table->decimal('total', 20, 4)->default(0);
            $table->index(['supplier_id', 'status', 'received_date'], 'grn_supplier_status_date_index');
            $table->index(['store_id', 'status'], 'grn_store_status_index');
        });

        Schema::table('goods_received_note_items', function (Blueprint $table) {
            $table->unsignedInteger('ordered_quantity')->nullable()->after('purchase_order_item_id');
            $table->unsignedInteger('previously_received_quantity')->default(0);
            $table->unsignedInteger('accepted_quantity')->default(0)->after('quantity');
            $table->unsignedInteger('rejected_quantity')->default(0)->after('accepted_quantity');
            $table->text('rejection_reason')->nullable();
            $table->json('product_snapshot')->nullable();
            $table->decimal('tax_rate', 9, 4)->default(0);
            $table->boolean('tax_recoverable')->default(true);
            $table->decimal('line_subtotal', 20, 4)->default(0);
            $table->decimal('tax_amount', 20, 4)->default(0);
            $table->decimal('nonrecoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('freight_amount', 20, 4)->default(0);
            $table->decimal('landed_cost', 20, 4)->default(0);
            $table->decimal('total_amount', 20, 4)->default(0);
            $table->unique(['goods_received_note_id', 'purchase_order_item_id'], 'grn_item_po_line_unique');
        });

        Schema::table('product_batches', function (Blueprint $table) {
            $table->foreignUlid('goods_received_note_item_id')->nullable()->unique()->constrained('goods_received_note_items')->restrictOnDelete();
            $table->integer('cost_adjustment_kobo')->default(0);
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->foreignUlid('goods_received_note_item_id')->nullable()->constrained('goods_received_note_items')->restrictOnDelete();
            $table->string('idempotency_key')->nullable()->unique();
            $table->index(['batch_id', 'type', 'quantity'], 'inventory_transactions_batch_type_quantity_index');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex('inventory_transactions_batch_type_quantity_index');
            $table->dropUnique(['idempotency_key']);
            $table->dropConstrainedForeignId('goods_received_note_item_id');
            $table->dropColumn('idempotency_key');
        });

        Schema::table('product_batches', function (Blueprint $table) {
            $table->dropUnique(['goods_received_note_item_id']);
            $table->dropConstrainedForeignId('goods_received_note_item_id');
            $table->dropColumn('cost_adjustment_kobo');
        });

        Schema::table('goods_received_note_items', function (Blueprint $table) {
            $table->dropUnique('grn_item_po_line_unique');
            $table->dropColumn([
                'ordered_quantity',
                'previously_received_quantity',
                'accepted_quantity',
                'rejected_quantity',
                'rejection_reason',
                'product_snapshot',
                'tax_rate',
                'tax_recoverable',
                'line_subtotal',
                'tax_amount',
                'nonrecoverable_tax_amount',
                'freight_amount',
                'landed_cost',
                'total_amount',
            ]);
        });

        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->dropIndex('grn_supplier_status_date_index');
            $table->dropIndex('grn_store_status_index');
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropConstrainedForeignId('reversal_journal_entry_id');
            $table->dropConstrainedForeignId('cancelled_by_id');
            $table->dropConstrainedForeignId('reversed_by_id');
            $table->dropColumn([
                'confirmed_at',
                'cancelled_at',
                'cancellation_reason',
                'reversed_at',
                'reversal_reason',
                'payment_terms_days',
                'supplier_snapshot',
                'store_snapshot',
                'subtotal',
                'tax_total',
                'freight_amount',
                'nonrecoverable_tax_amount',
                'additional_nonrecoverable_tax_amount',
                'landed_cost_total',
                'total',
            ]);
        });
    }
};
