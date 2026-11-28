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
            $table->string('purpose')->default('expense.admin')->after('amount');
        });

        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->string('expense_purpose')->nullable()->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('purpose');
        });

        Schema::table('payment_vouchers', function (Blueprint $table) {
            $table->dropColumn('expense_purpose');
        });
    }
};
