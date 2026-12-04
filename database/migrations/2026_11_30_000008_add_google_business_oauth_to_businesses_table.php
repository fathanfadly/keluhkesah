<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('google_oauth_email', 191)->nullable()->after('google_sync_error');
            $table->text('google_oauth_access_token')->nullable()->after('google_oauth_email');
            $table->text('google_oauth_refresh_token')->nullable()->after('google_oauth_access_token');
            $table->timestamp('google_oauth_expires_at')->nullable()->after('google_oauth_refresh_token');
            $table->string('google_gbp_account_name', 191)->nullable()->after('google_oauth_expires_at');
            $table->string('google_gbp_location_name', 191)->nullable()->after('google_gbp_account_name');
            $table->string('google_gbp_location_title', 191)->nullable()->after('google_gbp_location_name');
            $table->timestamp('google_gbp_connected_at')->nullable()->after('google_gbp_location_title');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'google_oauth_email',
                'google_oauth_access_token',
                'google_oauth_refresh_token',
                'google_oauth_expires_at',
                'google_gbp_account_name',
                'google_gbp_location_name',
                'google_gbp_location_title',
                'google_gbp_connected_at',
            ]);
        });
    }
};
