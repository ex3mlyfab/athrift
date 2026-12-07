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
        Schema::create('loan_guarantors', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('guarantor_user_id')->constrained('users')->restrictOnDelete();
            $table->unique(['loan_id', 'guarantor_user_id']);
            $table->index('guarantor_user_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loan_guarantors');
    }
};
