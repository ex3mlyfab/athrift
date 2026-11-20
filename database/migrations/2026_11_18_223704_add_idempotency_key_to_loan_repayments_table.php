<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->after('payment_method');
            $table->unique(['loan_id', 'idempotency_key'], 'loan_repayments_loan_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropUnique('loan_repayments_loan_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
