<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('po_number', 50)->unique();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignUlid('store_id')->constrained('stores')->restrictOnDelete();
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'partially_received', 'received', 'closed', 'cancelled', 'rejected'])->default('draft');
            $table->unsignedInteger('revision_number')->default(0);
            $table->ulid('pending_revision_id')->nullable();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->unsignedSmallInteger('payment_terms_days');
            $table->string('currency', 3)->default('NGN');
            $table->json('supplier_snapshot');
            $table->json('store_snapshot');
            $table->decimal('subtotal', 20, 4);
            $table->decimal('tax_total', 20, 4)->default(0);
            $table->decimal('total', 20, 4);
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('closure_reason')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'status']);
            $table->index(['store_id', 'status']);
            $table->index(['order_date', 'status']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('line_number');
            $table->text('description');
            $table->string('sku', 100)->nullable();
            $table->string('uom', 100)->nullable();
            $table->json('product_snapshot');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 20, 4);
            $table->decimal('tax_rate', 7, 4)->default(0);
            $table->decimal('line_subtotal', 20, 4);
            $table->decimal('line_tax', 20, 4)->default(0);
            $table->decimal('line_total', 20, 4);
            $table->timestamps();

            $table->unique(['purchase_order_id', 'line_number']);
            $table->index(['product_id', 'purchase_order_id']);
        });

        Schema::create('purchase_order_revisions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('reason');
            $table->json('before_snapshot');
            $table->json('after_snapshot');
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();

            $table->unique(['purchase_order_id', 'revision_number'], 'po_revisions_order_revision_unique');
            $table->index(['purchase_order_id', 'status']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('pending_revision_id')->references('id')->on('purchase_order_revisions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pending_revision_id');
        });

        Schema::dropIfExists('purchase_order_revisions');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
