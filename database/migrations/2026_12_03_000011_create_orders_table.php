<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('qr_card_id')->nullable()->constrained('qr_cards')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 32)->index(); // door_to_door | marketplace | web_self_service
            $table->string('marketplace_platform', 32)->nullable(); // shopee | tokopedia | tiktok | whatsapp
            $table->string('plan_code', 40)->default('digital_qr');
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('status', 32)->default('pending')->index(); // pending | waiting_verification | paid | expired | failed
            $table->string('payment_method', 40)->nullable();
            $table->string('external_ref', 120)->nullable()->index();
            $table->string('payment_url', 500)->nullable();
            $table->string('payment_proof_note', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
