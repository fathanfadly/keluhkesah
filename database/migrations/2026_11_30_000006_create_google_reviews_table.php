<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 191);
            $table->string('source', 32)->default('google_places'); // google_places, serpapi, manual
            $table->string('author_name', 191);
            $table->text('author_photo_url')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('relative_time', 100)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->text('owner_reply')->nullable();
            $table->jsonb('raw_payload')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'external_id']);
            $table->index(['business_id', 'rating']);
            $table->index(['business_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_reviews');
    }
};
