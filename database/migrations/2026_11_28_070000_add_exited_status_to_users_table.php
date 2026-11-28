<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('status', ['active', 'pending', 'suspended', 'inactive', 'exited'])
                ->default('pending')
                ->change();

            $table->timestamp('exited_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('exited_at');

            $table->enum('status', ['active', 'pending', 'suspended', 'inactive'])
                ->default('pending')
                ->change();
        });
    }
};
