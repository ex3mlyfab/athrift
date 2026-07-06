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
        Schema::create('tsca_upload_rows', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('tsca_upload_id');
            $table->foreign('tsca_upload_id')->references('id')->on('tsca_uploads')->onDelete('cascade');
            $table->string('ippis_no')->nullable();
            $table->string('name')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->enum('status', ['pending', 'processed', 'failed'])->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tsca_upload_rows');
    }
};
