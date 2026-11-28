<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_exit_requests', function (Blueprint $table): void {
            $table->unsignedInteger('payout_attempts')->default(0)->after('paid_at');
        });

        // Payouts confirmed before reversals existed were the first attempt;
        // seeding the counter keeps each retry's journal key unique.
        DB::table('membership_exit_requests')
            ->where('status', 'paid')
            ->update(['payout_attempts' => 1]);
    }

    public function down(): void
    {
        Schema::table('membership_exit_requests', function (Blueprint $table): void {
            $table->dropColumn('payout_attempts');
        });
    }
};
