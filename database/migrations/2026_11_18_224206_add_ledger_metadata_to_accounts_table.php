<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->enum('normal_balance', ['debit', 'credit'])->nullable()->after('type');
            $table->boolean('is_postable')->default(true)->after('normal_balance');
        });

        DB::table('accounts')->update(['normal_balance' => 'debit']);
        DB::table('accounts')
            ->whereIn('type', ['liability', 'equity', 'revenue'])
            ->update(['normal_balance' => 'credit']);
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn(['normal_balance', 'is_postable']);
        });
    }
};
