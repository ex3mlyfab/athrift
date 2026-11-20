<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table): void {
            $table->foreignUlid('member_id')->nullable()->after('account_id')
                ->constrained('users')->nullOnDelete();
            $table->string('memo')->nullable()->after('currency');
            $table->index(['account_id', 'id'], 'ledger_lines_account_id_id_index');
            $table->index('journal_entry_id', 'ledger_lines_journal_entry_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table): void {
            $table->dropIndex('ledger_lines_account_id_id_index');
            $table->dropIndex('ledger_lines_journal_entry_id_index');
            $table->dropConstrainedForeignId('member_id');
            $table->dropColumn('memo');
        });
    }
};
