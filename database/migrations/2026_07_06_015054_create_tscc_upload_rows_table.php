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
        Schema::create('tscc_upload_rows', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('tscc_upload_id');
            $table->foreign('tscc_upload_id')->references('id')->on('tscc_uploads')->onDelete('cascade');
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
        Schema::dropIfExists('tscc_upload_rows');
    }
};
