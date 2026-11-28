<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->boolean('interest_upfront')->default(false)->after('loan_type');
            $table->string('interest_rate_category', 20)->default('product')->after('interest_rate');
            $table->string('payout_bank_name', 100)->nullable()->after('disbursed_at');
            $table->string('payout_account_name', 120)->nullable()->after('payout_bank_name');
            $table->string('payout_account_number', 20)->nullable()->after('payout_account_name');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->dropColumn([
                'interest_upfront',
                'interest_rate_category',
                'payout_bank_name',
                'payout_account_name',
                'payout_account_number',
            ]);
        });
    }
};
