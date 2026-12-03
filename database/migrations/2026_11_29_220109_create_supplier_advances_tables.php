<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_advances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('advance_number')->unique();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignUlid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->string('currency', 3)->default('NGN');
            $table->date('payment_date');
            $table->text('description');
            $table->json('supplier_snapshot')->nullable();
            $table->enum('status', ['draft', 'pending_approval', 'paid', 'partially_applied', 'applied', 'partially_refunded', 'refunded', 'cancelled'])->default('draft');
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64);
            $table->foreignUlid('prepared_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'status', 'created_at'], 'supplier_advances_supplier_status_index');
        });

        Schema::create('supplier_advance_applications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('application_number')->unique();
            $table->foreignUlid('supplier_advance_id')->constrained('supplier_advances')->restrictOnDelete();
            $table->foreignUlid('supplier_payable_id')->constrained('supplier_payables')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64);
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['supplier_advance_id', 'supplier_payable_id'], 'supplier_advance_applications_advance_payable_index');
        });

        Schema::create('supplier_advance_transactions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_advance_id')->constrained('supplier_advances')->restrictOnDelete();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->enum('type', ['prepayment', 'application', 'refund']);
            $table->enum('direction', ['debit', 'credit']);
            $table->decimal('amount', 20, 4);
            $table->decimal('balance_after', 20, 4);
            $table->ulid('supplier_advance_application_id')->nullable();
            $table->foreign('supplier_advance_application_id', 'supplier_advance_tx_application_fk')
                ->references('id')->on('supplier_advance_applications')->restrictOnDelete();
            $table->foreignUlid('supplier_payable_id')->nullable()->constrained('supplier_payables')->restrictOnDelete();
            $table->foreignUlid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64)->nullable();
            $table->text('reason')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['supplier_advance_id', 'created_at'], 'supplier_advance_transactions_advance_date_index');
            $table->index(['supplier_id', 'type'], 'supplier_advance_transactions_supplier_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_advance_transactions');
        Schema::dropIfExists('supplier_advance_applications');
        Schema::dropIfExists('supplier_advances');
    }
};
