<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_fines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->decimal('amount', 15, 2);
            $table->string('reason');
            $table->string('collected_via', 20);
            $table->string('status', 20)->default('recorded');
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('savings_account_id')->nullable()->constrained('user_savings_accounts')->nullOnDelete();
            $table->foreignUlid('charged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_fines');
    }
};
