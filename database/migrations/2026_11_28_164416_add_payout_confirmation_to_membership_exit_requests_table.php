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
            $table->string('payout_reference', 100)->nullable()->after('rejection_reason');
            $table->foreignUlid('paid_by_id')->nullable()->after('payout_reference')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable()->after('paid_by_id');
        });

        // Exits approved before payout confirmation credited cash immediately,
        // so they are already paid. Marking them keeps the queue from posting
        // a second cash entry for the same payout.
        DB::table('membership_exit_requests')
            ->where('status', 'approved')
            ->update([
                'status' => 'paid',
                'paid_at' => DB::raw('reviewed_at'),
            ]);
    }

    public function down(): void
    {
        DB::table('membership_exit_requests')
            ->where('status', 'paid')
            ->update(['status' => 'approved']);

        Schema::table('membership_exit_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('paid_by_id');
            $table->dropColumn(['payout_reference', 'paid_at']);
        });
    }
};
