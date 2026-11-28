<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('product_batches')->where('status', 'available')->update(['status' => 'active']);
        DB::table('product_batches')->where('status', 'expired')->update(['status' => 'quarantined']);

        Schema::table('product_batches', function (Blueprint $table) {
            $table->enum('status', ['active', 'depleted', 'quarantined'])->default('active')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('product_batches')->where('status', 'active')->update(['status' => 'available']);
        DB::table('product_batches')->where('status', 'quarantined')->update(['status' => 'expired']);

        Schema::table('product_batches', function (Blueprint $table) {
            $table->enum('status', ['available', 'depleted', 'expired'])->default('available')->change();
        });
    }
};
