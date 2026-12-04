# Alur Operasional, Integrasi & Referensi Teknis — Keluh Kesah

Dokumen ini merangkum seluruh alur bisnis **3 Channel Penjualan**, konfigurasi integrasi pihak ketiga (Google OAuth, AI Insights, Midtrans), daftar lengkap route aplikasi, serta referensi variabel `.env`.

---

## 1. Alur 3 Channel Penjualan

```mermaid
flowchart TD
    A["Channel 1: Door-to-Door (1-QR Dinamis)"] --> A1["Admin cetak batch Smart QR + stiker PIN (/admin/qr-cards)"]
    A1 --> A2["Sales/Pembeli scan QR fisik (/q/KK-XXXXXX)"]
    A2 --> A3{"Sudah diklaim?"}
    A3 -->|Belum| A4["Form Aktivasi 1 Menit (/activate/KK-XXXXXX)"]
    A4 --> A5["Auto buat Usaha + Akun + Order Lunas + Magic Link"]
    A5 --> A6["QR fisik otomatis mengarah ke /r/{slug}"]
    A3 -->|Sudah| A6

    B["Channel 2: Marketplace (Shopee/Tokped/TikTok)"] --> B1["Admin input pesanan (/admin/marketplace/create)"]
    B1 --> B2["Auto buat Usaha + Akun + Order Lunas (+ opsional bind Smart QR)"]
    B2 --> B3["Admin unduh Stand PNG HD untuk cetak akrilik"]
    B3 --> B4["Kirim Magic Link (/claim-account/{token}) ke pembeli via WA/Chat"]

    C["Channel 3: Web Self-Service"] --> C1["Customer daftar & buat usaha (/businesses/create)"]
    C1 --> C2["Status: unpaid (Preview QR ber-watermark)"]
    C2 --> C3["Pilih paket: digital_qr / acrylic_stand"]
    C3 --> C4{"Driver Pembayaran"}
    C4 -->|manual| C5["Transfer bank -> Konfirmasi -> Admin klik Setujui (/admin)"]
    C4 -->|midtrans| C6["Bayar Midtrans Snap -> Webhook /webhooks/payment"]
    C5 --> C7["Order paid -> Usaha aktif & unduhan HD terbuka"]
    C6 --> C7
```

### Detail Operasional per Channel

#### A. Door-to-Door (1-QR Dinamis / Smart QR)
1. Admin/Sales membuka `/admin/qr-cards`, membuat batch baru (misalnya 20–50 kartu) sehingga setiap kartu mendapat kode unik `KK-XXXXXX` dan PIN aktivasi 6 digit.
2. Klik **Halaman Cetak Batch + Stiker PIN** (`/admin/qr-cards/print`) untuk mencetak layout QR fisik beserta stiker PIN yang ditempel di bagian belakang stand akrilik.
3. Saat kartu belum diklaim (`status = unclaimed`), memindai QR `/q/KK-XXXXXX` otomatis mengarah ke `/activate/KK-XXXXXX`.
4. Di lokasi toko:
   - Jika dibuka oleh **Sales/Admin yang sedang login**, PIN aktivasi otomatis di-bypass dan muncul form **Pencatatan Transaksi Lapangan** (Harga Deal, Metode Bayar, Catatan).
   - Jika dibuka sendiri oleh **Pembeli**, pembeli memasukkan 6 digit PIN dari stiker belakang stand.
5. Setelah disimpan, sistem otomatis membuat `Business` (`payment_status = paid`), mengikat `QrCard` (`status = active`), membuat akun customer + **Magic Link** klaim dashboard, dan menampilkan halaman sukses (`/activate/{code}/success`) lengkap dengan tombol **Kirim ke WhatsApp**.
6. Sejak detik itu, siapa pun yang memindai QR fisik `/q/KK-XXXXXX` akan langsung masuk ke halaman review Google toko tersebut (`/r/{slug}`).

#### B. Marketplace (Shopee / Tokopedia / TikTok Shop / WhatsApp)
1. Pembeli memesan stand QR melalui marketplace dan mengirimkan link Google Maps + foto/logo (jika ada).
2. Admin membuka `/admin/marketplace/create`, mengisi data toko, kontak pembeli, platform & nomor pesanan marketplace, harga transaksi, serta (opsional) mengikat ke kartu Smart QR yang masih `unclaimed`.
3. Setelah disimpan, transaksi langsung berstatus `paid` dan banner **Handoff Pembeli** muncul di `/admin` berisi:
   - Tombol **Salin Link Klaim Akun** (`/claim-account/{token}`)
   - Tombol **Kirim ke WhatsApp** dengan pesan otomatis
   - Tombol **Buka & Unduh Stand PNG HD** untuk langsung diproduksi/dicetak.

#### C. Web Self-Service (Paywall & Checkout)
1. Saat `SALES_WEB_PAYWALL_ENABLED=true`, usaha yang dibuat langsung oleh user `customer` via `/businesses/create` dimulai dengan `payment_status = unpaid` dan `is_active = false`.
2. Pemilik usaha tetap bebas mendesain tampilan Stand QR (upload background, pilih template, ubah teks & warna) dengan watermark preview.
3. Untuk mengaktifkan QR & membuka unduhan PNG HD/SVG tanpa watermark, pemilik usaha memilih paket di halaman `/businesses/{business}/qr`:
   - `digital_qr` (default `Rp 49.000`) — Paket QR Digital Mandiri
   - `acrylic_stand` (default `Rp 99.000`) — Paket Stand Akrilik Siap Pajang
4. Pembayaran:
   - **Mode `manual`**: Customer transfer ke rekening pada `config/sales.php` lalu kirim catatan bukti transfer (`POST /orders/{order}/confirm-manual`). Order masuk antrean **Verifikasi Pembayaran** di `/admin` untuk disetujui atau ditolak oleh Staff/Admin.
   - **Mode `midtrans`**: Customer diarahkan ke halaman Midtrans Snap (`payment_url`). Setelah lunas, Midtrans memanggil `POST /webhooks/payment` dan `Order::markAsPaid()` otomatis mengaktifkan `Business`.
   - **Testing Lokal**: Saat `APP_ENV=local` / `APP_DEBUG=true`, tersedia tombol **Simulasi Lunas Instan** (`POST /orders/{order}/simulate-paid`) untuk menguji flow tanpa transfer nyata.

---

## 2. Integrasi Sinkronisasi Ulasan Google & AI Insights

### A. Provider Sinkronisasi Ulasan (`GOOGLE_REVIEWS_PROVIDER`)
| Mode | Biaya | Kapasitas Ulasan | Syarat Konfigurasi |
| --- | --- | --- | --- |
| **`google_business_profile`** (OAuth) | **Gratis Rp 0** | **100% seluruh ulasan resmi** | `GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET`, `GOOGLE_OAUTH_REDIRECT_URI` |
| **`google_places`** | Sesuai kuota Google Cloud | Maks ~5 ulasan terbaru | `GOOGLE_PLACES_API_KEY` + `google_place_id` pada usaha |
| **`serpapi`** | Sesuai kredit SerpAPI | Multi-halaman (`SERPAPI_MAX_PAGES`) | `SERPAPI_API_KEY` + `google_place_id` pada usaha |
| **Impor Manual / Bulk / Contoh** | Gratis | Tidak terbatas | Langsung dari modal **Impor / Contoh** di `/reviews` |

> Jika `GOOGLE_REVIEWS_PROVIDER=auto`, sistem memprioritaskan: **Google Business Profile OAuth** (jika usaha sudah terhubung) → **SerpAPI** → **Google Places API**.

**Setup Singkat Google Business Profile OAuth (Google Cloud Console):**
1. Buat OAuth 2.0 Client ID tipe *Web application*.
2. Aktifkan API: *Google Business Profile Account Management API*, *My Business Business Information API*, dan *Google My Business API* (reviews).
3. Tambahkan Authorized Redirect URI:
   - Lokal: `http://127.0.0.1:8000/google-business/callback`
   - Produksi: `https://keluhkesah.my.id/google-business/callback`
4. Isi `GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET`, dan `GOOGLE_OAUTH_REDIRECT_URI` di `.env`.

### B. Engine Rangkuman Keluh Kesah (`AI_INSIGHTS_PROVIDER`)
- `auto`: Memakai **Gemini** jika `GEMINI_API_KEY` diisi → fallback ke **OpenAI** jika `OPENAI_API_KEY` diisi → fallback ke **Analisis Lokal** (`local`, gratis & berjalan 100% offline).
- `gemini`: Menggunakan Google Gemini API (default model `gemini-2.5-flash`).
- `openai`: Menggunakan OpenAI Chat Completions API (default model `gpt-4o-mini`).
- `local`: Analisis kata kunci & sentimen Bahasa Indonesia bawaan tanpa panggilan API eksternal.

---

## 3. Daftar Lengkap Routes (`routes/web.php`)

### Publik & Webhook
| Method | URI | Controller | Fungsi |
| --- | --- | --- | --- |
| `GET` | `/` | `HomeController` | Landing page & pratinjau stand demo |
| `GET` | `/r/{slug}` | `PublicReviewController@show` | Halaman scan QR pelanggan / direct redirect Google |
| `POST` | `/r/{slug}/google-click` | `PublicReviewController@trackGoogleClick` | Catat klik menuju Google Review |
| `POST` | `/r/{slug}/feedback` | `PublicReviewController@submitFeedback` | Simpan ulasan/keluhan dari halaman scan |
| `GET` | `/q/{code}` | `SmartQrController@resolve` | Resolver dinamis 1-QR (`unclaimed` → aktivasi, `active` → review) |
| `GET` | `/activate/{code}` | `SmartQrController@showActivate` | Form aktivasi Smart QR 1 menit |
| `POST` | `/activate/{code}` | `SmartQrController@activate` | Proses klaim & aktivasi Smart QR |
| `GET` | `/activate/{code}/success` | `SmartQrController@success` | Ringkasan sukses aktivasi + link klaim akun |
| `GET` | `/claim-account/{token}` | `AccountClaimController@show` | Halaman setel password customer via Magic Link |
| `POST` | `/claim-account/{token}` | `AccountClaimController@store` | Simpan password & auto-login ke dashboard |
| `POST` | `/webhooks/payment` | `PaymentWebhookController@handle` | Webhook notifikasi pembayaran (CSRF-exempt) |

### Autentikasi & Pemilik Usaha (`middleware: auth`)
| Method | URI | Controller | Fungsi |
| --- | --- | --- | --- |
| `GET/POST` | `/login`, `/register`, `/logout` | `AuthController` | Autentikasi akun |
| `GET` | `/dashboard` | `DashboardController` | Dashboard analitik & ringkasan usaha |
| `GET` | `/businesses` | `BusinessController@index` | Daftar usaha & pencarian |
| `GET/POST` | `/businesses/create`, `/businesses` | `BusinessController@create/store` | Tambah usaha baru |
| `GET/PUT/DELETE` | `/businesses/{business}/edit`, `/businesses/{business}` | `BusinessController@edit/update/destroy` | Ubah / hapus usaha |
| `GET` | `/businesses/{business}/qr` | `BusinessController@qr` | Studio desain Stand QR, checkout & statistik usaha |
| `GET` | `/businesses/{business}/qr/download` | `BusinessController@downloadQr` | Unduh QR mentah format `svg` / `png` |
| `POST` | `/businesses/{business}/background` | `BusinessController@updateBackground` | Upload / hapus background custom stand |
| `POST` | `/businesses/{business}/checkout` | `CheckoutController@store` | Buat/perbarui tagihan aktivasi |
| `POST` | `/orders/{order}/confirm-manual` | `CheckoutController@confirmManual` | Kirim bukti transfer manual |
| `POST` | `/orders/{order}/simulate-paid` | `CheckoutController@simulatePaid` | Simulasi lunas instan (khusus environment lokal) |
| `GET` | `/reviews` | `ReviewInsightController@index` | Halaman ulasan Google & rangkuman keluh kesah |
| `POST` | `/businesses/{business}/reviews/sync` | `ReviewInsightController@sync` | Tarik ulasan Google via provider aktif |
| `POST` | `/businesses/{business}/reviews/analyze` | `ReviewInsightController@analyze` | Jalankan analisis keluh kesah AI / Lokal |
| `POST` | `/businesses/{business}/reviews/import` | `ReviewInsightController@import` | Impor contoh / 1 ulasan / tempel massal |
| `DELETE` | `/businesses/{business}/reviews/{googleReview}` | `ReviewInsightController@destroyReview` | Hapus 1 ulasan tersimpan |
| `GET` | `/businesses/{business}/google-business/connect` | `GoogleBusinessOAuthController@redirect` | Mulai OAuth Google Business Profile |
| `GET` | `/google-business/callback` | `GoogleBusinessOAuthController@callback` | Callback OAuth Google |
| `POST` | `/businesses/{business}/google-business/location` | `GoogleBusinessOAuthController@selectLocation` | Pilih cabang saat akun mengelola >1 lokasi |
| `DELETE` | `/businesses/{business}/google-business/disconnect` | `GoogleBusinessOAuthController@disconnect` | Putuskan koneksi OAuth Google Bisnis |

### Panel Admin & Sales (`prefix: /admin`, `middleware: auth, staff`)
| Method | URI | Controller | Fungsi |
| --- | --- | --- | --- |
| `GET` | `/admin` | `Admin\SalesDashboardController@index` | Ringkasan omzet 3 channel, antrean verifikasi & log order |
| `POST` | `/admin/orders/{order}/approve` | `Admin\SalesDashboardController@approveOrder` | Setujui pembayaran manual & aktifkan usaha |
| `POST` | `/admin/orders/{order}/reject` | `Admin\SalesDashboardController@rejectOrder` | Tolak bukti pembayaran manual |
| `POST` | `/admin/users/{user}/claim-link` | `Admin\SalesDashboardController@regenerateClaimLink` | Terbitkan ulang Magic Link klaim akun |
| `GET/POST` | `/admin/marketplace/create`, `/admin/marketplace` | `Admin\MarketplaceOrderController@create/store` | Input & provisioning pesanan Marketplace |
| `GET` | `/admin/qr-cards` | `Admin\QrBatchController@index` | Kelola inventaris stok kartu Smart QR |
| `POST` | `/admin/qr-cards/batches` | `Admin\QrBatchController@storeBatch` | Generate batch kartu Smart QR baru |
| `GET` | `/admin/qr-cards/print` | `Admin\QrBatchController@printBatch` | Halaman cetak batch QR fisik + stiker PIN |
| `PATCH` | `/admin/qr-cards/{qrCard}/toggle` | `Admin\QrBatchController@toggleStatus` | Nonaktifkan / aktifkan kembali kartu Smart QR |

---

## 4. Referensi Variabel `.env`

| Variabel | Default | Keterangan |
| --- | --- | --- |
| `APP_URL` | `http://localhost:8000` | Base URL untuk QR scan (`/r/...`, `/q/...`) & magic link |
| `DB_CONNECTION` | `pgsql` | Driver database PostgreSQL |
| `SALES_WEB_PAYWALL_ENABLED` | `true` | Aktifkan paywall untuk usaha baru buatan customer web |
| `SALES_PLAN_DIGITAL_PRICE` | `49000` | Harga Paket QR Digital Mandiri (IDR) |
| `SALES_PLAN_ACRYLIC_PRICE` | `99000` | Harga Paket Stand Akrilik Siap Pajang (IDR) |
| `PAYMENT_GATEWAY_DRIVER` | `manual` | `manual` (transfer bank) atau `midtrans` (Snap) |
| `PAYMENT_WEBHOOK_SECRET` | `""` | Secret verifikasi webhook kustom (non-Midtrans) |
| `SALES_BANK_NAME` | `BCA / QRIS` | Nama bank tujuan transfer manual |
| `SALES_BANK_ACCOUNT` | `1234567890` | Nomor rekening tujuan transfer manual |
| `SALES_BANK_HOLDER` | `Keluh Kesah Digital` | Nama pemilik rekening transfer manual |
| `SALES_WHATSAPP_ADMIN` | `6281234567890` | Nomor WhatsApp admin/CS (format `62...`) |
| `MIDTRANS_IS_PRODUCTION` | `false` | `false` untuk Sandbox, `true` untuk Production |
| `MIDTRANS_SERVER_KEY` | `""` | Midtrans Server Key |
| `MIDTRANS_CLIENT_KEY` | `""` | Midtrans Client Key |
| `GOOGLE_OAUTH_CLIENT_ID` | `""` | Client ID OAuth Google Business Profile |
| `GOOGLE_OAUTH_CLIENT_SECRET` | `""` | Client Secret OAuth Google Business Profile |
| `GOOGLE_OAUTH_REDIRECT_URI` | `""` | Redirect URI `/google-business/callback` |
| `GOOGLE_GBP_MAX_PAGES` | `20` | Batas halaman pagination penarikan ulasan GBP |
| `GOOGLE_REVIEWS_PROVIDER` | `auto` | `auto`, `google_business_profile`, `google_places`, `serpapi` |
| `GOOGLE_PLACES_API_KEY` | `""` | API key Google Places (opsional) |
| `SERPAPI_API_KEY` | `""` | API key SerpAPI (opsional) |
| `SERPAPI_MAX_PAGES` | `3` | Jumlah maksimal halaman SerpAPI per sinkronisasi |
| `AI_INSIGHTS_PROVIDER` | `auto` | `auto`, `gemini`, `openai`, `local` |
| `GEMINI_API_KEY` | `""` | API key Google Gemini |
| `GEMINI_MODEL` | `gemini-2.5-flash` | Model Gemini yang dipakai |
| `OPENAI_API_KEY` | `""` | API key OpenAI |
| `OPENAI_MODEL` | `gpt-4o-mini` | Model OpenAI yang dipakai |

---

## 5. Checklist Deploy Produksi & Troubleshooting

### Checklist Deploy Produksi
1. Set `APP_ENV=production`, `APP_DEBUG=false`, dan `APP_URL=https://keluhkesah.my.id`.
2. Jalankan migrasi & optimasi cache:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
3. Pastikan direktori `storage/` dan `bootstrap/cache/` dapat ditulis oleh user web server (`www-data`).

### Troubleshooting Umum
- **Gambar background atau logo tidak muncul**: Jalankan `php artisan storage:link` dan pastikan `APP_URL` sesuai domain aktif.
- **Konfigurasi harga/rekening di `.env` tidak terbaca**: Pastikan nama variabel menggunakan key resmi (`SALES_PLAN_DIGITAL_PRICE`, `SALES_BANK_ACCOUNT`, dst.) lalu jalankan `php artisan config:clear`.
- **QR Code tidak bisa di-scan di HP saat testing lokal**: Ganti `APP_URL` ke IP LAN komputer (mis. `http://192.168.1.10:8000`) dan jalankan `php artisan serve --host=0.0.0.0 --port=8000` agar HP dalam jaringan Wi-Fi yang sama dapat mengaksesnya.
