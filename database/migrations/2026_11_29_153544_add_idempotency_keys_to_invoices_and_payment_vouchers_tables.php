<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->unique()->after('reference');
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
        });

        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->unique()->after('voucher_number');
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });

        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });
    }
};
