<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dividends', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('reference', 40)->unique();
            $table->string('financial_year', 9)->unique();
            $table->date('basis_date');
            $table->decimal('total_amount', 15, 2);
            $table->unsignedBigInteger('total_shares')->default(0);
            $table->string('status', 20)->default('declared');
            $table->foreignUlid('declared_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dividends');
    }
};
