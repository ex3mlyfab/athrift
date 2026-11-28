<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_exit_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('share_quantity')->default(0)->after('net_payout');
            $table->decimal('share_refund', 15, 2)->default(0)->after('share_quantity');
            $table->foreignUlid('share_transaction_id')->nullable()->after('journal_entry_id')
                ->constrained('share_transactions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('membership_exit_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('share_transaction_id');
            $table->dropColumn(['share_quantity', 'share_refund']);
        });
    }
};
