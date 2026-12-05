<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Web Self-Service Paywall
    |--------------------------------------------------------------------------
    |
    | When enabled, businesses created directly by regular customers via the
    | website start in an "unpaid" state (inactive QR + watermarked preview)
    | until checkout is completed. Staff/Admin accounts bypass this paywall.
    |
    */

    'web_paywall_enabled' => env('SALES_WEB_PAYWALL_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Door-to-Door Smart QR Activation PIN
    |--------------------------------------------------------------------------
    |
    | Set to false (default) for frictionless door-to-door onboarding: scan the
    | physical barcode/QR and activate immediately without typing a back-sticker PIN.
    |
    */

    'require_activation_pin' => (bool) env('SALES_REQUIRE_ACTIVATION_PIN', false),

    /*
    |--------------------------------------------------------------------------
    | Self-Service Packages (IDR)
    |--------------------------------------------------------------------------
    */

    'plans' => [
        'digital_pdf' => [
            'code' => 'digital_pdf',
            'name' => 'Paket PDF Siap Print (5 Usaha)',
            'price' => (int) env('SALES_PLAN_DIGITAL_PRICE', 20000),
            'quota' => (int) env('SALES_PLAN_DIGITAL_QUOTA', 5),
            'fulfillment_type' => 'digital',
            'badge' => 'Hemat • 5 Barcode',
            'description' => 'Tanpa akrilik & NFC. Unduh PDF siap print untuk ditempel di berbagai tempat (meja, kasir, kaca) — bisa untuk 5 kali pembuatan barcode usaha.',
            'features' => [
                'Kuota untuk 5 kali pembuatan barcode usaha / cabang',
                'File PDF siap cetak (A5, 2x A6, & 4x Stiker A4) + PNG HD & SVG',
                'Aktif instan selamanya tanpa biaya bulanan',
                'Dashboard analitik scan & rangkuman keluh kesah',
            ],
        ],
        'acrylic_nfc' => [
            'code' => 'acrylic_nfc',
            'name' => 'Paket Stand Akrilik + NFC',
            'price' => (int) env('SALES_PLAN_ACRYLIC_PRICE', 45000),
            'quota' => 0,
            'fulfillment_type' => 'physical_nfc',
            'badge' => 'Tap NFC & Scan QR',
            'description' => 'Stand meja Akrilik tertanam chip NFC + QR Code. Pelanggan cukup tempel HP atau scan QR — kami cetak, program NFC, dan kirim ke alamat Anda.',
            'features' => [
                '1x Stand Akrilik cetak profesional + Chip NFC tertanam',
                'Pelanggan bisa Tap HP (NFC) maupun Scan QR langsung ke Google Review',
                'Akses PDF siap print & QR digital langsung aktif sekarang juga',
                'Tracking status produksi, write NFC, hingga nomor resi kurir',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway & Manual Payment Configuration
    |--------------------------------------------------------------------------
    |
    | Supported drivers: "manual", "midtrans"
    |
    */

    'payment' => [
        'driver' => env('PAYMENT_GATEWAY_DRIVER', 'manual'),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),

        'manual' => [
            'bank_name' => env('SALES_BANK_NAME', 'BCA / QRIS'),
            'account_number' => env('SALES_BANK_ACCOUNT', '1234567890'),
            'account_holder' => env('SALES_BANK_HOLDER', 'Keluh Kesah Digital'),
            'whatsapp_admin' => env('SALES_WHATSAPP_ADMIN', '6281234567890'),
        ],

        'midtrans' => [
            'server_key' => env('MIDTRANS_SERVER_KEY', ''),
            'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
            'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        ],
    ],

];
