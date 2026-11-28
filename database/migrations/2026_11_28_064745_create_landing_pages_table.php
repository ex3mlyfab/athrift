<?php

declare(strict_types=1);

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
        Schema::create('landing_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('hero_eyebrow')->nullable();
            $table->string('hero_headline');
            $table->string('hero_subheadline', 700)->nullable();
            $table->string('primary_cta_label')->default('Open an account');
            $table->string('primary_cta_url')->default('/register');
            $table->string('secondary_cta_label')->nullable();
            $table->string('secondary_cta_url')->nullable();
            $table->string('hero_note')->nullable();
            $table->json('stats')->nullable();
            $table->json('features')->nullable();
            $table->json('steps')->nullable();
            $table->json('testimonials')->nullable();
            $table->json('faqs')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_address', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('landing_pages');
    }
};
