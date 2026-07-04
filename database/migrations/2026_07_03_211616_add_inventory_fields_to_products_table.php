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
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_inventory_tracked')->default(true)->after('type');
            $table->ulid('revenue_account_id')->nullable()->after('is_active');
            $table->ulid('cogs_account_id')->nullable()->after('revenue_account_id');
            $table->ulid('inventory_account_id')->nullable()->after('cogs_account_id');

            $table->foreign('revenue_account_id')->references('id')->on('accounts')->nullOnDelete();
            $table->foreign('cogs_account_id')->references('id')->on('accounts')->nullOnDelete();
            $table->foreign('inventory_account_id')->references('id')->on('accounts')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['revenue_account_id']);
            $table->dropForeign(['cogs_account_id']);
            $table->dropForeign(['inventory_account_id']);
            $table->dropColumn(['is_inventory_tracked', 'revenue_account_id', 'cogs_account_id', 'inventory_account_id']);
        });
    }
};
