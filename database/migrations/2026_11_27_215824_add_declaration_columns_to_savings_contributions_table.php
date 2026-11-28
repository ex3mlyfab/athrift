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
        Schema::table('savings_contributions', function (Blueprint $table) {
            $table->string('channel')->nullable()->after('type');
            $table->string('external_reference')->nullable()->after('reference');
            $table->timestamp('declared_at')->nullable()->after('external_reference');
            $table->timestamp('confirmed_at')->nullable()->after('declared_at');
            $table->foreignUlid('confirmed_by_id')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->string('failure_reason')->nullable()->after('confirmed_by_id');
            $table->index(['status', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('savings_contributions', function (Blueprint $table) {
            $table->dropIndex(['status', 'type']);
            $table->dropConstrainedForeignId('confirmed_by_id');
            $table->dropColumn(['channel', 'external_reference', 'declared_at', 'confirmed_at', 'failure_reason']);
        });
    }
};
