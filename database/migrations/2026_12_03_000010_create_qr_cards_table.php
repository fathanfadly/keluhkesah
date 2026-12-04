<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_cards', function (Blueprint $table) {
            $table->id();
            $table->string('batch_name', 64)->index();
            $table->string('code', 24)->unique();
            $table->text('activation_pin');
            $table->string('status', 24)->default('unclaimed')->index(); // unclaimed | active | disabled
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('activated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('activated_channel', 32)->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_cards');
    }
};
