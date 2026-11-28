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
        Schema::table('savings_contributions', function (Blueprint $table) {
            $table->string('idempotency_key', 100)->nullable()->after('reference');
            $table->unique(['user_savings_account_id', 'idempotency_key'], 'savings_contributions_account_idempotency_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('savings_contributions', function (Blueprint $table) {
            $table->dropUnique('savings_contributions_account_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
