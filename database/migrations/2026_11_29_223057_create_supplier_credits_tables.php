<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_credits', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('credit_number')->unique();
            $table->string('supplier_credit_number');
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('source_type');
            $table->ulid('source_id');
            $table->enum('type', ['price_credit', 'return'])->index();
            $table->date('credit_date');
            $table->decimal('amount', 20, 4);
            $table->string('currency', 3)->default('NGN');
            $table->text('reason');
            $table->json('source_snapshot')->nullable();
            $table->enum('status', [
                'draft',
                'pending_approval',
                'approved',
                'partially_applied',
                'applied',
                'partially_refunded',
                'refunded',
                'cancelled',
                'reversed',
            ])->default('draft')->index();
            $table->text('override_reason')->nullable();
            $table->foreignUlid('override_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('prepared_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('reversal_journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'supplier_credit_number']);
            $table->index(['supplier_id', 'status']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('supplier_credit_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_credit_id')->constrained('supplier_credits')->cascadeOnDelete();
            $table->foreignUlid('invoice_item_id')->nullable()->constrained('invoice_items')->restrictOnDelete();
            $table->foreignUlid('goods_received_note_item_id')->nullable()->constrained('goods_received_note_items')->restrictOnDelete();
            $table->foreignUlid('product_batch_id')->nullable()->constrained('product_batches')->restrictOnDelete();
            $table->text('description');
            $table->integer('quantity');
            $table->decimal('unit_amount', 20, 4);
            $table->decimal('subtotal', 20, 4);
            $table->decimal('vat_amount', 20, 4)->default('0.0000');
            $table->decimal('inventory_amount', 20, 4)->default('0.0000');
            $table->decimal('variance_amount', 20, 4)->default('0.0000');
            $table->decimal('amount', 20, 4);
            $table->timestamps();

            $table->index(['supplier_credit_id', 'goods_received_note_item_id'], 'supplier_credit_items_grn_line_index');
            $table->index(['supplier_credit_id', 'invoice_item_id']);
        });

        Schema::create('supplier_credit_applications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('application_number')->unique();
            $table->foreignUlid('supplier_credit_id')->constrained('supplier_credits')->restrictOnDelete();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignUlid('supplier_payable_id')->constrained('supplier_payables')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64);
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['supplier_credit_id', 'supplier_payable_id'], 'supplier_credit_applications_payable_index');
            $table->index(['supplier_id', 'created_at']);
        });

        Schema::create('supplier_credit_transactions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_credit_id')->constrained('supplier_credits')->restrictOnDelete();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->enum('type', ['approval', 'application', 'refund', 'reversal'])->index();
            $table->enum('direction', ['debit', 'credit']);
            $table->decimal('amount', 20, 4);
            $table->decimal('balance_after', 20, 4);
            $table->ulid('supplier_credit_application_id')->nullable();
            $table->foreign('supplier_credit_application_id', 'supplier_credit_tx_application_fk')
                ->references('id')->on('supplier_credit_applications')->restrictOnDelete();
            $table->foreignUlid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64)->nullable();
            $table->text('reason')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['supplier_credit_id', 'type']);
            $table->index(['supplier_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_credit_transactions');
        Schema::dropIfExists('supplier_credit_applications');
        Schema::dropIfExists('supplier_credit_items');
        Schema::dropIfExists('supplier_credits');
    }
};
