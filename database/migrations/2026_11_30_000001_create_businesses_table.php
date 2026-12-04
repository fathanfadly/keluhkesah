<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category', 80)->default('Lainnya');
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('google_place_id')->nullable();
            $table->text('google_review_url')->nullable();
            $table->text('welcome_message')->nullable();
            $table->string('brand_color', 20)->default('#0F766E');
            $table->string('logo_path')->nullable();
            $table->string('redirect_mode', 20)->default('landing');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('scans_count')->default(0);
            $table->unsignedBigInteger('google_clicks_count')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
