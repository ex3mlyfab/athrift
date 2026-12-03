<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('supplier_invoice_number')->nullable()->after('reference');
            $table->string('supplier_invoice_number_normalized')->nullable()->after('supplier_invoice_number');
            $table->string('bill_type', 20)->nullable()->after('supplier_invoice_number_normalized');
            $table->unsignedSmallInteger('payment_terms_days')->nullable()->after('bill_type');
            $table->decimal('subtotal', 20, 4)->nullable()->after('payment_terms_days');
            $table->decimal('tax_total', 20, 4)->default(0)->after('subtotal');
            $table->decimal('nonrecoverable_tax_amount', 20, 4)->default(0)->after('tax_total');
            $table->decimal('freight_amount', 20, 4)->default(0)->after('nonrecoverable_tax_amount');
            $table->decimal('landed_cost_total', 20, 4)->default(0)->after('freight_amount');
            $table->decimal('matched_grn_amount', 20, 4)->default(0)->after('landed_cost_total');
            $table->decimal('variance_amount', 20, 4)->default(0)->after('matched_grn_amount');
            $table->string('variance_status', 20)->nullable()->after('variance_amount');
            $table->foreignUlid('journal_entry_id')->nullable()->after('variance_status')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('prepared_by')->nullable()->after('journal_entry_id')->constrained('users')->nullOnDelete();
            $table->foreignUlid('submitted_by')->nullable()->after('prepared_by')->constrained('users')->nullOnDelete();
            $table->foreignUlid('approved_by')->nullable()->after('submitted_by')->constrained('users')->nullOnDelete();
            $table->foreignUlid('posted_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            $table->foreignUlid('disputed_by')->nullable()->after('posted_by')->constrained('users')->nullOnDelete();
            $table->foreignUlid('cancelled_by')->nullable()->after('disputed_by')->constrained('users')->nullOnDelete();
            $table->foreignUlid('variance_override_by')->nullable()->after('cancelled_by')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('variance_override_by');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->timestamp('posted_at')->nullable()->after('approved_at');
            $table->timestamp('disputed_at')->nullable()->after('posted_at');
            $table->timestamp('cancelled_at')->nullable()->after('disputed_at');
            $table->text('dispute_reason')->nullable()->after('cancelled_at');
            $table->text('cancellation_reason')->nullable()->after('dispute_reason');
            $table->text('variance_override_reason')->nullable()->after('cancellation_reason');
            $table->json('supplier_snapshot')->nullable()->after('variance_override_reason');
            $table->unique(['supplier_id', 'supplier_invoice_number_normalized'], 'invoices_supplier_number_unique');
            $table->index(['supplier_id', 'status', 'due_date'], 'invoices_supplier_status_due_index');
            $table->enum('status', ['draft', 'sent', 'paid', 'overdue', 'cancelled', 'pending_match', 'approved', 'posted', 'partially_paid', 'disputed'])->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_supplier_number_unique');
            $table->dropIndex('invoices_supplier_status_due_index');
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropConstrainedForeignId('prepared_by');
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('posted_by');
            $table->dropConstrainedForeignId('disputed_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropConstrainedForeignId('variance_override_by');
            $table->dropColumn([
                'supplier_invoice_number',
                'supplier_invoice_number_normalized',
                'bill_type',
                'payment_terms_days',
                'subtotal',
                'tax_total',
                'nonrecoverable_tax_amount',
                'freight_amount',
                'landed_cost_total',
                'matched_grn_amount',
                'variance_amount',
                'variance_status',
                'submitted_at',
                'approved_at',
                'posted_at',
                'disputed_at',
                'cancelled_at',
                'dispute_reason',
                'cancellation_reason',
                'variance_override_reason',
                'supplier_snapshot',
            ]);
            $table->enum('status', ['draft', 'sent', 'paid', 'overdue', 'cancelled'])->default('draft')->change();
        });
    }
};
