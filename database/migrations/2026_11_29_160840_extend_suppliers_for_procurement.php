<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('code', 50)->nullable()->unique()->after('id');
            $table->string('legal_name')->nullable()->after('name');
            $table->unsignedInteger('payment_terms_days')->default(30)->after('address');
            $table->decimal('credit_limit', 20, 4)->nullable()->after('payment_terms_days');
            $table->decimal('default_vat_rate', 5, 4)->default(0)->after('credit_limit');
            $table->decimal('default_wht_rate', 5, 4)->default(0)->after('default_vat_rate');
            $table->text('bank_details')->nullable()->after('account_details');
            $table->enum('bank_details_status', ['missing', 'pending', 'approved'])->default('missing')->after('bank_details');
            $table->foreignUlid('bank_details_updated_by')->nullable()->after('bank_details_status')
                ->constrained('users')->nullOnDelete();
            $table->foreignUlid('bank_details_approved_by')->nullable()->after('bank_details_updated_by')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('bank_details_approved_at')->nullable()->after('bank_details_approved_by');
            $table->timestamp('bank_details_changed_at')->nullable()->after('bank_details_approved_at');
        });

        DB::table('suppliers')->whereNull('code')->orderBy('id')->chunkById(100, function ($suppliers): void {
            foreach ($suppliers as $supplier) {
                DB::table('suppliers')->where('id', $supplier->id)->update([
                    'code' => 'SUP-'.$supplier->id,
                ]);
            }
        });

        DB::table('suppliers')->where('status', 'suspended')->update(['status' => 'inactive']);

        Schema::table('suppliers', function (Blueprint $table) {
            $table->enum('status', ['active', 'inactive', 'blocked'])->default('active')->change();
        });
    }

    public function down(): void
    {
        DB::table('suppliers')->where('status', 'blocked')->update(['status' => 'inactive']);

        Schema::table('suppliers', function (Blueprint $table) {
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active')->change();
            $table->dropUnique(['code']);
            $table->dropConstrainedForeignId('bank_details_approved_by');
            $table->dropConstrainedForeignId('bank_details_updated_by');
            $table->dropColumn([
                'code',
                'legal_name',
                'payment_terms_days',
                'credit_limit',
                'default_vat_rate',
                'default_wht_rate',
                'bank_details',
                'bank_details_status',
                'bank_details_approved_at',
                'bank_details_changed_at',
            ]);
        });
    }
};
