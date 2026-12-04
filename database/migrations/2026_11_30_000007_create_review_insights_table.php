<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('engine', 32)->default('local'); // gemini, openai, local
            $table->string('model_name', 100)->nullable();
            $table->unsignedInteger('analyzed_reviews_count')->default(0);
            $table->unsignedInteger('complaint_reviews_count')->default(0);
            $table->decimal('average_rating', 3, 2)->nullable();
            $table->text('executive_summary');
            $table->jsonb('top_complaints')->default('[]');
            $table->jsonb('strengths')->default('[]');
            $table->jsonb('action_recommendations')->default('[]');
            $table->jsonb('sentiment_breakdown')->default('{}');
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['business_id', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_insights');
    }
};
