<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 24)->default('customer')->after('email')->index();
            $table->string('phone', 32)->nullable()->after('role');
            $table->string('claim_token', 64)->nullable()->unique()->after('remember_token');
            $table->timestamp('claim_token_expires_at')->nullable()->after('claim_token');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->string('acquisition_channel', 32)->default('web_self_service')->after('is_active')->index();
            $table->string('payment_status', 32)->default('paid')->after('acquisition_channel')->index();
            $table->timestamp('paid_at')->nullable()->after('payment_status');
            $table->string('external_order_ref', 120)->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'acquisition_channel',
                'payment_status',
                'paid_at',
                'external_order_ref',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'phone',
                'claim_token',
                'claim_token_expires_at',
            ]);
        });
    }
};
