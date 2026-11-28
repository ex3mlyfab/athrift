<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_disbursements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('loan_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('reference', 30)->unique();
            $table->string('status')->default('prepared');
            $table->decimal('gross_amount', 15, 2);
            $table->decimal('flat_interest', 15, 2)->default(0);
            $table->decimal('processing_fee', 15, 2)->default(0);
            $table->decimal('net_amount', 15, 2);
            $table->string('bank_name', 100)->nullable();
            $table->string('account_name', 120)->nullable();
            $table->string('account_number', 20)->nullable();
            $table->foreignUlid('prepared_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('prepared_at')->nullable();
            $table->foreignUlid('completed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'prepared_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_disbursements');
    }
};
