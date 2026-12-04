<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('qr_scan_id')->nullable()->constrained('qr_scans')->nullOnDelete();
            $table->string('reviewer_name', 120)->nullable();
            $table->unsignedSmallInteger('rating');
            $table->text('comment')->nullable();
            $table->boolean('redirected_to_google')->default(false);
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_feedbacks');
    }
};
