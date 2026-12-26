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
            'is_highlighted' => false,
            'badge' => 'Hemat • 5 Barcode',
            'description' => 'Tanpa akrilik & NFC. Unduh PDF siap print untuk ditempel di berbagai tempat (meja, kasir, kaca) — berlaku untuk 5 kali pembuatan barcode usaha.',
            'features' => [
                'Kuota untuk 5 kali pembuatan barcode usaha / cabang',
                'File PDF siap cetak (A5, 2× A6, & 4× Stiker A4) + PNG HD & SVG',
                'Aktif instan selamanya tanpa biaya bulanan',
                'Dashboard analitik scan & rangkuman keluh kesah',
            ],
            'cta_label' => 'Pilih Paket PDF 5 Usaha',
        ],
        'acrylic_nfc' => [
            'code' => 'acrylic_nfc',
            'name' => 'Paket Komplit Akrilik + NFC (3 Usaha)',
            'price' => (int) env('SALES_PLAN_ACRYLIC_PRICE', 45000),
            'quota' => 3,
            'fulfillment_type' => 'physical_nfc',
            'is_highlighted' => true,
            'badge' => 'Terlaris • 1 Akrilik + 2 Barcode',
            'description' => '1× Stand Akrilik + Chip NFC + Barcode dikirim ke alamat Anda, PLUS tambahan 2 kali input nama usaha (barcode PDF saja tanpa akrilik & NFC). Total 3 usaha.',
            'features' => [
                '1× Stand Akrilik premium + Chip NFC tertanam + Barcode (dikirim)',
                'Bonus 2× kuota pembuatan barcode usaha tambahan (tanpa akrilik & NFC)',
                'Total 3 usaha aktif — pelanggan bisa Tap HP (NFC) & Scan QR',
                'File PDF siap print langsung terbuka + tracking produksi & resi',
            ],
            'cta_label' => 'Pesan Paket Komplit (3 Usaha)',
        ],
        'acrylic_nfc_single' => [
            'code' => 'acrylic_nfc_single',
            'name' => 'Paket Stand Akrilik + NFC (1 Usaha)',
            'price' => (int) env('SALES_PLAN_ACRYLIC_SINGLE_PRICE', 20000),
            'quota' => 1,
            'fulfillment_type' => 'physical_nfc',
            'is_highlighted' => false,
            'badge' => 'Akrilik + NFC Satuan',
            'description' => 'Stand meja Akrilik + Chip NFC tertanam untuk 1 usaha. Pelanggan cukup tempel HP (NFC) atau scan QR — kami cetak, program NFC, dan kirim ke alamat Anda.',
            'features' => [
                '1× Stand Akrilik cetak profesional + Chip NFC tertanam (dikirim)',
                'Pelanggan bisa Tap HP (NFC) maupun Scan QR langsung ke Google Review',
                'File PDF siap print & QR digital untuk usaha ini langsung aktif',
                'Tracking status produksi, write NFC, hingga nomor resi kurir',
            ],
            'cta_label' => 'Pesan Stand Akrilik + NFC',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway & Manual Payment Configuration
    |--------------------------------------------------------------------------
    |
    | Supported drivers: "manual", "doku"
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

        'doku' => [
            'is_production' => filter_var(env('DOKU_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN),
            'client_id' => env('DOKU_CLIENT_ID', ''),
            'secret_key' => env('DOKU_SECRET_KEY', ''),
            'payment_scope' => env('DOKU_PAYMENT_SCOPE', 'all'), // all | qris_only | qris_ewallet
            'fallback_method_types' => array_slice(array_values(array_unique(array_intersect(
                array_map('trim', explode(',', (string) env('DOKU_FALLBACK_METHOD_TYPES', 'VIRTUAL_ACCOUNT_BNI,EMONEY_DOKU'))),
                ['VIRTUAL_ACCOUNT_BNI', 'VIRTUAL_ACCOUNT_BRI', 'VIRTUAL_ACCOUNT_DOKU', 'EMONEY_DOKU'],
            ))), 0, 2),
            'payment_due_minutes' => (int) env('DOKU_PAYMENT_DUE_MINUTES', 60), // default DOKU 60 menit
        ],
    ],

];
