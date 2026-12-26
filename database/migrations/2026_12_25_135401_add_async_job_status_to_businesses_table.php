<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('google_sync_status', 24)->default('idle')->after('google_sync_error');
            $table->string('ai_analysis_status', 24)->default('idle')->after('google_sync_status');
            $table->text('ai_analysis_error')->nullable()->after('ai_analysis_status');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['google_sync_status', 'ai_analysis_status', 'ai_analysis_error']);
        });
    }
};
