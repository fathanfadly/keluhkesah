<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 140);
            $table->string('badge', 80)->nullable();
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('quota')->default(1);
            $table->string('fulfillment_type', 30)->default('digital'); // digital | physical_nfc
            $table->boolean('is_highlighted')->default(false);
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->string('cta_label', 80)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Seed the 3 default packages immediately so fresh deploys & existing installs work out of the box
        $now = now();
        DB::table('sales_plans')->insert([
            [
                'code' => 'digital_pdf',
                'name' => 'Paket PDF Siap Print (5 Usaha)',
                'badge' => 'Hemat • 5 Barcode',
                'price' => (int) config('sales.plans.digital_pdf.price', 20000),
                'quota' => (int) config('sales.plans.digital_pdf.quota', 5),
                'fulfillment_type' => 'digital',
                'is_highlighted' => false,
                'description' => 'Tanpa akrilik & NFC. Unduh PDF siap print untuk ditempel di berbagai tempat (meja, kasir, kaca) — berlaku untuk 5 kali pembuatan barcode usaha.',
                'features' => json_encode([
                    'Kuota untuk 5 kali pembuatan barcode usaha / cabang',
                    'File PDF siap cetak (A5, 2× A6, & 4× Stiker A4) + PNG HD & SVG',
                    'Aktif instan selamanya tanpa biaya bulanan',
                    'Dashboard analitik scan & rangkuman keluh kesah',
                ], JSON_UNESCAPED_UNICODE),
                'cta_label' => 'Pilih Paket PDF 5 Usaha',
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'acrylic_nfc',
                'name' => 'Paket Komplit Akrilik + NFC (3 Usaha)',
                'badge' => 'Terlaris • 1 Akrilik + 2 Barcode',
                'price' => (int) config('sales.plans.acrylic_nfc.price', 45000),
                'quota' => 3,
                'fulfillment_type' => 'physical_nfc',
                'is_highlighted' => true,
                'description' => '1× Stand Akrilik + Chip NFC + Barcode dikirim ke alamat Anda, PLUS tambahan 2 kali input nama usaha (barcode PDF saja tanpa akrilik & NFC). Total 3 usaha.',
                'features' => json_encode([
                    '1× Stand Akrilik premium + Chip NFC tertanam + Barcode (dikirim)',
                    'Bonus 2× kuota pembuatan barcode usaha tambahan (tanpa akrilik & NFC)',
                    'Total 3 usaha aktif — pelanggan bisa Tap HP (NFC) & Scan QR',
                    'File PDF siap print langsung terbuka + tracking produksi & resi',
                ], JSON_UNESCAPED_UNICODE),
                'cta_label' => 'Pesan Paket Komplit (3 Usaha)',
                'sort_order' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'acrylic_nfc_single',
                'name' => 'Paket Stand Akrilik + NFC (1 Usaha)',
                'badge' => 'Akrilik + NFC Satuan',
                'price' => 20000,
                'quota' => 1,
                'fulfillment_type' => 'physical_nfc',
                'is_highlighted' => false,
                'description' => 'Stand meja Akrilik + Chip NFC tertanam untuk 1 usaha. Pelanggan cukup tempel HP (NFC) atau scan QR — kami cetak, program NFC, dan kirim ke alamat Anda.',
                'features' => json_encode([
                    '1× Stand Akrilik cetak profesional + Chip NFC tertanam (dikirim)',
                    'Pelanggan bisa Tap HP (NFC) maupun Scan QR langsung ke Google Review',
                    'File PDF siap print & QR digital untuk usaha ini langsung aktif',
                    'Tracking status produksi, write NFC, hingga nomor resi kurir',
                ], JSON_UNESCAPED_UNICODE),
                'cta_label' => 'Pesan Stand Akrilik + NFC',
                'sort_order' => 3,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('sales_plans');
    }
};
