<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dividends', function (Blueprint $table): void {
            $table->decimal('wht_rate', 5, 2)->default(0)->after('total_shares');
            $table->decimal('wht_total', 15, 2)->default(0)->after('wht_rate');
            $table->timestamp('wht_remitted_at')->nullable()->after('wht_total');
            $table->foreignUlid('wht_remittance_entry_id')->nullable()->after('wht_remitted_at')->constrained('journal_entries')->nullOnDelete();
        });

        Schema::table('dividend_allocations', function (Blueprint $table): void {
            $table->decimal('wht_amount', 15, 2)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('dividend_allocations', function (Blueprint $table): void {
            $table->dropColumn('wht_amount');
        });

        Schema::table('dividends', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('wht_remittance_entry_id');
            $table->dropColumn(['wht_rate', 'wht_total', 'wht_remitted_at']);
        });
    }
};
