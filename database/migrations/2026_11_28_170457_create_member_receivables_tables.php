<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_receivables', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('source_id', 120)->nullable();
            $table->string('reference', 40)->unique();
            $table->string('description', 255);
            $table->decimal('amount', 15, 2);
            $table->decimal('settled_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('open');
            $table->string('idempotency_key')->unique();
            $table->timestamp('issued_at');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['type', 'source_id']);
        });

        Schema::create('member_receivable_allocations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('member_receivable_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('source_id', 120);
            $table->decimal('amount', 15, 2);
            $table->string('idempotency_key')->unique();
            $table->timestamps();

            $table->index(['member_receivable_id', 'created_at'], 'mra_receivable_created_index');
            $table->index(['type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_receivable_allocations');
        Schema::dropIfExists('member_receivables');
    }
};
