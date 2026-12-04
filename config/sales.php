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
        'digital_qr' => [
            'code' => 'digital_qr',
            'name' => 'Paket QR Digital Mandiri',
            'price' => (int) env('SALES_PLAN_DIGITAL_PRICE', 49000),
            'badge' => 'Paling Cepat',
            'description' => 'Aktif instan selamanya. Bebas unduh file Stand PNG HD & SVG siap cetak sendiri + Dashboard Analitik & Keluh Kesah.',
            'features' => [
                'QR Code aktif permanen (tanpa biaya bulanan)',
                'Unduh desain Stand Meja PNG HD & QR SVG tanpa watermark',
                'Bebas kustomisasi foto background & warna brand',
                'Dashboard scan, klik Google & rangkuman keluh kesah',
            ],
        ],
        'acrylic_stand' => [
            'code' => 'acrylic_stand',
            'name' => 'Paket Stand Akrilik Siap Pajang',
            'price' => (int) env('SALES_PLAN_ACRYLIC_PRICE', 99000),
            'badge' => 'Terima Beres',
            'description' => 'QR langsung aktif sekarang + kami cetak & kirim Stand Meja Akrilik ke alamat usaha Anda.',
            'features' => [
                'Semua fitur Paket QR Digital Mandiri',
                'Termasuk cetak Stand Akrilik meja ukuran A6 siap pajang',
                'QR sudah terhubung ke Google Maps usaha Anda',
                'Bantuan setup langsung via WhatsApp Admin',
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
