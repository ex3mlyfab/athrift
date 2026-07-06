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
        Schema::create('tsca_uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('month');
            $table->integer('year');
            $table->string('file_path');
            $table->ulid('uploader_id')->nullable(); // Depending on User id type, it's char(26)
            $table->foreign('uploader_id')->references('id')->on('users')->onDelete('set null');
            $table->enum('status', ['pending', 'approved', 'processing', 'completed', 'failed'])->default('pending');
            $table->ulid('approver_id')->nullable();
            $table->foreign('approver_id')->references('id')->on('users')->onDelete('set null');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tsca_uploads');
    }
};
