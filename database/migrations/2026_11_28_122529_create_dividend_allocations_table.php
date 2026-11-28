<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dividend_allocations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('dividend_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('shares_held');
            $table->decimal('amount', 15, 2);
            $table->string('status', 20)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['dividend_id', 'user_id']);
            $table->index(['status', 'dividend_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dividend_allocations');
    }
};
