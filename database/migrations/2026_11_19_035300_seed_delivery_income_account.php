<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Backfill the delivery income account and mapping for existing databases.
     */
    public function up(): void
    {
        if (! DB::table('accounts')->where('code', '4600')->exists()) {
            DB::table('accounts')->insert([
                'id' => (string) Str::ulid(),
                'code' => '4600',
                'name' => 'Delivery Income',
                'type' => 'revenue',
                'normal_balance' => 'credit',
                'is_postable' => true,
                'parent_id' => null,
                'description' => 'Courier and delivery fees charged on marketplace orders',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! DB::table('account_mappings')->where('purpose', 'revenue.delivery')->exists()) {
            DB::table('account_mappings')->insert([
                'id' => (string) Str::ulid(),
                'purpose' => 'revenue.delivery',
                'account_id' => DB::table('accounts')->where('code', '4600')->value('id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('account_mappings')->where('purpose', 'revenue.delivery')->delete();
        DB::table('accounts')->where('code', '4600')->delete();
    }
};
