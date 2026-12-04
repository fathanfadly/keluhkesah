<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->decimal('google_rating', 3, 2)->nullable()->after('google_review_url');
            $table->unsignedInteger('google_reviews_total')->default(0)->after('google_rating');
            $table->timestamp('google_last_synced_at')->nullable()->after('google_reviews_total');
            $table->string('google_sync_provider', 32)->nullable()->after('google_last_synced_at');
            $table->text('google_sync_error')->nullable()->after('google_sync_provider');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'google_rating',
                'google_reviews_total',
                'google_last_synced_at',
                'google_sync_provider',
                'google_sync_error',
            ]);
        });
    }
};
