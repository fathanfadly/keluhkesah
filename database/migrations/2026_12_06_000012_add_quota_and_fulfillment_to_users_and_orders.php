<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('digital_qr_quota')->default(0)->after('claim_token_expires_at');
            $table->unsignedInteger('digital_qr_quota_total')->default(0)->after('digital_qr_quota');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('amount');
            $table->unsignedInteger('quota_granted')->default(0)->after('quantity');
            $table->timestamp('quota_applied_at')->nullable()->after('quota_granted');

            $table->string('fulfillment_type', 30)->default('digital')->after('quota_applied_at');
            $table->string('fulfillment_status', 30)->default('completed')->after('fulfillment_type');

            $table->string('shipping_name', 120)->nullable()->after('fulfillment_status');
            $table->string('shipping_phone', 40)->nullable()->after('shipping_name');
            $table->text('shipping_address')->nullable()->after('shipping_phone');
            $table->string('shipping_city', 100)->nullable()->after('shipping_address');
            $table->string('shipping_postal_code', 20)->nullable()->after('shipping_city');
            $table->string('shipping_notes', 255)->nullable()->after('shipping_postal_code');

            $table->string('shipping_courier', 60)->nullable()->after('shipping_notes');
            $table->string('shipping_tracking_number', 100)->nullable()->after('shipping_courier');
            $table->timestamp('shipped_at')->nullable()->after('shipping_tracking_number');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');

            $table->index(['fulfillment_type', 'fulfillment_status']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['fulfillment_type', 'fulfillment_status']);
            $table->dropColumn([
                'quantity',
                'quota_granted',
                'quota_applied_at',
                'fulfillment_type',
                'fulfillment_status',
                'shipping_name',
                'shipping_phone',
                'shipping_address',
                'shipping_city',
                'shipping_postal_code',
                'shipping_notes',
                'shipping_courier',
                'shipping_tracking_number',
                'shipped_at',
                'delivered_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['digital_qr_quota', 'digital_qr_quota_total']);
        });
    }
};
