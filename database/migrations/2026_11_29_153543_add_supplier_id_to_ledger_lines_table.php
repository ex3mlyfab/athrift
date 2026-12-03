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
        Schema::table('ledger_lines', function (Blueprint $table) {
            $table->foreignUlid('supplier_id')->nullable()->after('member_id')
                ->constrained('suppliers')->nullOnDelete();
            $table->index('supplier_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table) {
            $table->dropIndex('ledger_lines_supplier_id_index');
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
