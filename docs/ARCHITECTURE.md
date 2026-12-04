# Arsitektur & Skema Database — Keluh Kesah

Dokumen ini menjelaskan struktur kode, relasi basis data, lapisan service, autentikasi/otorisasi, dan prinsip keamanan yang digunakan pada proyek **Keluh Kesah**.

---

## 1. Struktur Direktori Utama

```text
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/
│   │   │   │   ├── SalesDashboardController.php   # Dashboard sales, verifikasi bayar, regenerate claim link
│   │   │   │   ├── MarketplaceOrderController.php # Input order Shopee/Tokopedia/TikTok/WA
│   │   │   │   └── QrBatchController.php          # Generate batch Smart QR, halaman print + stiker PIN
│   │   │   ├── AccountClaimController.php         # Aktivasi akun customer via Magic Link
│   │   │   ├── AuthController.php                 # Login, Register, Logout
│   │   │   ├── BusinessController.php             # CRUD Usaha, halaman QR & Stand, download SVG/PNG, upload background
│   │   │   ├── CheckoutController.php             # Checkout self-service, konfirmasi manual, simulasi lunas lokal
│   │   │   ├── DashboardController.php            # Analitik owner (KPI, tren 14 hari, ulasan terbaru)
│   │   │   ├── GoogleBusinessOAuthController.php  # OAuth GBP Rp 0 (connect, callback, pilih lokasi, disconnect)
│   │   │   ├── HomeController.php                 # Landing page + demo QR live
│   │   │   ├── PaymentWebhookController.php       # Webhook Midtrans / custom gateway (CSRF-exempt)
│   │   │   ├── PublicReviewController.php         # Halaman scan /r/{slug}, tracking klik Google & feedback
│   │   │   ├── ReviewInsightController.php        # Halaman ulasan, sync, analisis AI/lokal, impor
│   │   │   └── SmartQrController.php              # Resolver /q/{code} & form aktivasi 1-QR /activate/{code}
│   │   └── Middleware/
│   │       ├── EnsureStaffRole.php                # Alias 'staff' (izinkan role admin & sales)
│   │       └── HandleInertiaRequests.php          # Shared props auth user & flash messages
│   ├── Models/
│   │   ├── User.php
│   │   ├── Business.php
│   │   ├── QrCard.php
│   │   ├── Order.php
│   │   ├── QrScan.php
│   │   ├── ReviewFeedback.php
│   │   ├── GoogleReview.php
│   │   └── ReviewInsight.php
│   └── Services/
│       ├── QrCodeService.php                      # Render QR Code SVG/PNG via bacon/bacon-qr-code
│       ├── GoogleBusinessProfileService.php       # OAuth2 & Google Business Profile API client
│       ├── GoogleReviewSyncService.php            # Orkestrasi sinkronisasi ulasan (GBP / Places / SerpAPI)
│       ├── ComplaintInsightService.php            # Analisis keluh kesah (Gemini / OpenAI / Local heuristic)
│       ├── CustomerProvisioningService.php        # Auto-buat/temukan akun customer + issue magic claim token
│       └── PaymentService.php                     # Pembuatan tagihan (Manual / Midtrans Snap) & verifikasi webhook
├── config/
│   ├── sales.php                                  # Konfigurasi paywall, paket harga, rekening manual & Midtrans
│   └── services.php                               # Konfigurasi Google OAuth, Places, SerpAPI, Gemini & OpenAI
├── database/
│   ├── migrations/                                # 14 file migrasi PostgreSQL
│   └── seeders/DatabaseSeeder.php                 # Akun admin demo, 2 usaha contoh, 6 Smart QR, data scan 14 hari
└── resources/js/
    ├── Layouts/AppLayout.vue                      # Shell utama + navbar responsif + drawer mobile/tablet
    ├── Components/
    │   ├── AdminSubNav.vue                        # Navigasi tab panel admin (Ringkasan, Marketplace, Stok QR)
    │   ├── BusinessForm.vue                       # Form tambah/edit usaha + pratinjau layar HP live
    │   └── GoogleIcon.vue
    └── Pages/
        ├── Welcome.vue                            # Landing page publik
        ├── Dashboard.vue                          # Dashboard analitik pemilik usaha
        ├── Auth/                                  # Login.vue, Register.vue, ClaimAccount.vue
        ├── Businesses/                            # Index.vue, Create.vue, Edit.vue, QrStand.vue
        ├── Reviews/Index.vue                      # Manajemen ulasan, OAuth GBP, AI insight & modal impor
        ├── Public/                                # ReviewPage.vue, InactiveBusiness.vue, QrActivate.vue, QrActivateSuccess.vue
        └── Admin/                                 # Index.vue, MarketplaceCreate.vue, QrCards.vue, QrCardsPrint.vue
```

---

## 2. Diagram Relasi Database (ERD)

```mermaid
erDiagram
    USERS ||--o{ BUSINESSES : owns
    USERS ||--o{ ORDERS : places
    BUSINESSES ||--o{ QR_SCANS : tracks
    BUSINESSES ||--o{ REVIEW_FEEDBACKS : collects
    BUSINESSES ||--o{ GOOGLE_REVIEWS : syncs
    BUSINESSES ||--o{ REVIEW_INSIGHTS : generates
    BUSINESSES ||--o{ QR_CARDS : links
    BUSINESSES ||--o{ ORDERS : unlocks
    QR_CARDS ||--o{ ORDERS : associated_with

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        string role "admin | sales | customer"
        string phone
        string claim_token UK
        timestamp claim_token_expires_at
    }

    BUSINESSES {
        bigint id PK
        bigint user_id FK
        string name
        string slug UK
        string category
        string google_place_id
        string google_review_url
        string redirect_mode "landing | direct"
        boolean is_active
        string acquisition_channel "door_to_door | marketplace | web_self_service"
        string payment_status "unpaid | pending_verification | paid | complimentary"
        timestamp paid_at
        string background_path
        text google_oauth_access_token "encrypted"
        text google_oauth_refresh_token "encrypted"
        string google_gbp_location_name
        float google_rating
        int google_reviews_total
        int scans_count
        int google_clicks_count
    }

    QR_CARDS {
        bigint id PK
        string batch_name
        string code UK "KK-XXXXXX"
        text activation_pin "encrypted 6-digit"
        string status "unclaimed | active | disabled"
        bigint business_id FK
        bigint activated_by_user_id FK
        string activated_channel
        timestamp activated_at
    }

    ORDERS {
        bigint id PK
        string order_number UK "INV-YYYYMMDD-XXXXXX"
        bigint user_id FK
        bigint business_id FK
        bigint qr_card_id FK
        bigint created_by_user_id FK
        string channel "door_to_door | marketplace | web_self_service"
        string marketplace_platform
        string plan_code "digital_qr | acrylic_stand"
        int amount
        string status "pending | waiting_verification | paid | expired | failed"
        string payment_method
        string external_ref
        string payment_url
        text payment_proof_note
        timestamp paid_at
    }

    QR_SCANS {
        bigint id PK
        bigint business_id FK
        string ip_hash
        string device_type
        boolean clicked_google
        timestamp clicked_google_at
    }

    REVIEW_FEEDBACKS {
        bigint id PK
        bigint business_id FK
        string reviewer_name
        int rating
        text comment
        boolean redirected_to_google
    }

    GOOGLE_REVIEWS {
        bigint id PK
        bigint business_id FK
        string external_id
        string source
        string author_name
        int rating
        text comment
        timestamp reviewed_at
    }

    REVIEW_INSIGHTS {
        bigint id PK
        bigint business_id FK
        string engine "gemini | openai | local"
        text executive_summary
        json top_complaints
        json top_praises
        json action_items
        int analyzed_reviews_count
        timestamp generated_at
    }
```

---

## 3. Lapisan Service (`app/Services`)

| Service | Tanggung Jawab |
| --- | --- |
| **`QrCodeService`** | Menghasilkan QR Code vektor **SVG** dan raster **PNG** (memakai `bacon/bacon-qr-code`), mendukung pewarnaan hex kustom sesuai warna brand usaha maupun hitam klasik. |
| **`CustomerProvisioningService`** | Dipakai pada aktivasi Door-to-Door & input Marketplace untuk membuat atau menemukan akun `User` berdasarkan email/WhatsApp, menetapkan role `customer`, dan menerbitkan `claim_token` berlaku 30 hari agar pemilik usaha dapat menetapkan password via `/claim-account/{token}`. |
| **`PaymentService`** | Membuat transaksi `Order` untuk paket `digital_qr` / `acrylic_stand`, mendukung driver `manual` (rekening transfer + konfirmasi bukti) dan `midtrans` (Snap API redirect URL), serta memverifikasi signature webhook (SHA-512 Midtrans atau secret header). |
| **`GoogleBusinessProfileService`** | Mengelola alur OAuth2 Google Business Profile (redirect, tukar authorization code, auto-refresh access token terenkripsi, listing account & multi-location, serta penarikan 100% ulasan resmi). |
| **`GoogleReviewSyncService`** | Memilih provider sinkronisasi otomatis (`google_business_profile` -> `serpapi` -> `google_places`), melakukan upsert ke tabel `google_reviews`, dan memperbarui `google_rating` serta `google_reviews_total` pada `Business`. |
| **`ComplaintInsightService`** | Menganalisis seluruh ulasan Google + feedback internal untuk menghasilkan `executive_summary`, daftar keluhan utama (`top_complaints`), hal paling disukai (`top_praises`), dan rekomendasi perbaikan (`action_items`) menggunakan **Gemini**, **OpenAI**, atau **mesin heuristik lokal Bahasa Indonesia** (gratis tanpa API key). |

---

## 4. Hak Akses & Keamanan

### Role Pengguna (`users.role`)
- **`admin`**: Akses penuh ke seluruh fitur pemilik usaha + seluruh Panel Admin (`/admin/*`) + bypass paywall web & bypass PIN aktivasi Smart QR.
- **`sales`**: Akses ke fitur usaha miliknya + Panel Penjualan & Stok QR (`/admin/*`) + bypass PIN saat mengaktifkan Smart QR di lapangan (Door-to-Door).
- **`customer`**: Akses ke Dashboard, Usaha Saya, QR Stand, Ulasan & Keluh Kesah milik sendiri (dilindungi pengecekan kepemilikan di setiap controller; staff juga dapat mengelola usaha untuk kebutuhan operasional).

### Mekanisme Keamanan Utama
- **Enkripsi di Database**: `qr_cards.activation_pin`, `businesses.google_oauth_access_token`, dan `businesses.google_oauth_refresh_token` disimpan memakai Eloquent cast `'encrypted'` dan disembunyikan dari serialisasi JSON (`$hidden`).
- **Verifikasi PIN Anti-Timing Attack**: `QrCard::verifyPin()` memakai `hash_equals()`.
- **Magic Link Klaim Akun**: Token acak 48 karakter (`Str::random(48)`), kedaluwarsa otomatis 30 hari, dan langsung dihapus setelah password disetel.
- **Webhook Pembayaran**: Hanya endpoint `POST /webhooks/payment` yang dikecualikan dari CSRF (`bootstrap/app.php`), dengan validasi signature di `PaymentWebhookController` / `PaymentService`.
- **Reverse Proxy Ready**: `$middleware->trustProxies(at: '*')` diaktifkan untuk kompatibilitas Nginx/Cloudflare/HTTPS deployment.
