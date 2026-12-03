<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->nullableUlidMorphs('source');
            $table->string('document_type', 40);
            $table->string('document_number');
            $table->date('document_date');
            $table->date('due_date');
            $table->decimal('original_amount', 20, 4);
            $table->decimal('recognized_amount', 20, 4);
            $table->decimal('settled_amount', 20, 4)->default(0);
            $table->decimal('outstanding_amount', 20, 4);
            $table->enum('status', ['open', 'partially_settled', 'settled', 'cancelled'])->default('open');
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['source_type', 'source_id'], 'supplier_payables_source_unique');
            $table->unique(['supplier_id', 'document_type', 'document_number'], 'supplier_payables_document_unique');
            $table->index(['supplier_id', 'status'], 'supplier_payables_supplier_status_index');
            $table->index(['supplier_id', 'due_date'], 'supplier_payables_supplier_due_index');
        });

        Schema::create('supplier_payable_adjustments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_payable_id')->constrained('supplier_payables')->restrictOnDelete();
            $table->string('type', 40);
            $table->enum('direction', ['debit', 'credit']);
            $table->decimal('amount', 20, 4);
            $table->nullableUlidMorphs('source');
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['supplier_payable_id', 'created_at'], 'supplier_payable_adjustments_payable_date_index');
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_voucher_id')->constrained('payment_vouchers')->restrictOnDelete();
            $table->foreignUlid('supplier_payable_id')->constrained('supplier_payables')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->decimal('wht_amount', 20, 4)->default(0);
            $table->foreignUlid('reversal_of_id')->nullable()->constrained('supplier_payment_allocations')->nullOnDelete();
            $table->string('idempotency_key')->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['payment_voucher_id', 'supplier_payable_id'], 'supplier_payment_allocations_voucher_payable_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payable_adjustments');
        Schema::dropIfExists('supplier_payables');
    }
};
