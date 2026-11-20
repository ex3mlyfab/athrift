<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->nullableUlidMorphs('source');
            $table->string('idempotency_key')->nullable()->unique()->after('reference');
            $table->foreignUlid('fiscal_period_id')->nullable()->after('transaction_date')
                ->constrained('fiscal_periods')->restrictOnDelete();
            $table->foreignUlid('posted_by')->nullable()->after('created_by')
                ->constrained('users')->nullOnDelete();
            $table->foreignUlid('reversal_of_id')->nullable()->after('posted_by')
                ->constrained('journal_entries')->nullOnDelete();
            $table->text('reversal_reason')->nullable()->after('reversal_of_id');
            $table->enum('status', ['draft', 'posted', 'reversed', 'voided'])->default('draft')->change();
        });

        DB::table('fiscal_periods')->insertOrIgnore([
            'id' => (string) str()->ulid(),
            'name' => now()->format('Y-m'),
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropUnique(['idempotency_key']);
            $table->dropConstrainedForeignId('fiscal_period_id');
            $table->dropConstrainedForeignId('posted_by');
            $table->dropConstrainedForeignId('reversal_of_id');
            $table->dropMorphs('source');
            $table->dropColumn(['idempotency_key', 'reversal_reason']);
            $table->enum('status', ['draft', 'posted', 'voided'])->default('draft')->change();
        });
    }
};
