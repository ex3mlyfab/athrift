<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->string('status')->default('draft')->change();
            $table->string('payment_method', 20)->nullable()->after('expense_purpose');
            $table->string('payment_reference')->nullable()->after('payment_method');
            $table->date('payment_date')->nullable()->after('payment_reference');
            $table->decimal('wht_rate', 9, 4)->default(0)->after('amount');
            $table->decimal('wht_total', 20, 4)->default(0)->after('wht_rate');
            $table->decimal('net_total', 20, 4)->default(0)->after('wht_total');
            $table->foreignUlid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('submitted_by');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('confirmed_at')->nullable()->after('approved_at');
            $table->foreignUlid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable()->after('reversed_by');
            $table->text('reversal_reason')->nullable()->after('reversed_at');
            $table->foreignUlid('reversal_journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->index(['supplier_id', 'status'], 'payment_vouchers_supplier_status_index');
            $table->index(['status', 'created_at'], 'payment_vouchers_status_created_index');
        });

        DB::table('payment_vouchers')->update(['net_total' => DB::raw('amount')]);

        Schema::create('supplier_payment_attempts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_voucher_id')->constrained('payment_vouchers')->restrictOnDelete();
            $table->string('attempt_type', 20);
            $table->unsignedInteger('attempt_number');
            $table->string('idempotency_key')->unique();
            $table->char('request_hash', 64);
            $table->string('status', 20);
            $table->string('payment_reference')->nullable();
            $table->text('failure_reason')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['payment_voucher_id', 'attempt_number'], 'supplier_payment_attempts_number_unique');
            $table->index(['payment_voucher_id', 'created_at'], 'supplier_payment_attempts_voucher_date_index');
        });

        Schema::create('supplier_wht_remittances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('remittance_number')->unique();
            $table->foreignUlid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignUlid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3)->default('NGN');
            $table->string('reference');
            $table->date('remitted_at');
            $table->foreignUlid('remitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->char('request_hash', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['supplier_id', 'remitted_at'], 'supplier_wht_remittances_supplier_date_index');
        });

        Schema::create('supplier_wht_remittance_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_wht_remittance_id')->constrained('supplier_wht_remittances')->restrictOnDelete();
            $table->ulid('supplier_payment_allocation_id');
            $table->foreign('supplier_payment_allocation_id', 'supplier_wht_items_allocation_fk')
                ->references('id')->on('supplier_payment_allocations')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['supplier_wht_remittance_id', 'supplier_payment_allocation_id'], 'supplier_wht_items_remittance_allocation_unique');
            $table->index('supplier_payment_allocation_id', 'supplier_wht_items_allocation_index');
        });
    }

    public function down(): void
    {
        if (DB::table('supplier_payment_attempts')->exists()
            || DB::table('supplier_wht_remittances')->exists()
            || DB::table('payment_vouchers')->whereIn('status', ['failed', 'reversed'])->exists()) {
            throw new RuntimeException('Supplier payment workflow evidence must be retained; this migration cannot be rolled back.');
        }

        Schema::dropIfExists('supplier_wht_remittance_items');
        Schema::dropIfExists('supplier_wht_remittances');
        Schema::dropIfExists('supplier_payment_attempts');

        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->dropIndex(['supplier_id', 'status']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('reversal_journal_entry_id');
            $table->dropColumn('reversal_reason');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn('reversed_at');
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['confirmed_at', 'approved_at']);
            $table->dropColumn('submitted_at');
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropColumn(['net_total', 'wht_total', 'wht_rate', 'payment_date', 'payment_reference', 'payment_method']);
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'paid', 'rejected'])->default('draft')->change();
        });
    }
};
