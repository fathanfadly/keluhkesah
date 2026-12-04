# Keluh Kesah (`keluhkesah.my.id`)

Platform SaaS **QR Code Google Review, Stand Meja Siap Cetak, & Rangkuman Keluh Kesah Pelanggan** untuk UMKM, cafe, restoran, klinik, salon, dan bisnis lokal Indonesia.

Mendukung operasional **3 channel penjualan** secara terpadu: **Door-to-Door (1-QR Dinamis / Smart QR)**, **Marketplace (Shopee / Tokopedia / TikTok Shop)**, dan **Web Self-Service (Paywall & Checkout)**.

---

## Fitur Utama

1. **QR Code & Stand Meja Siap Cetak (`/businesses/{business}/qr`)**
   - 5 tampilan Stand Meja: **Background Custom Full-Bleed** (upload foto/poster 2:3 dengan kontrol kontras & overlay) + 4 template bawaan (*Google Classic*, *Minimalis Akrilik*, *Dark Elegan*, *Brand Full*).
   - Kustomisasi teks stand secara live, pilihan warna QR (Hitam Klasik / Warna Brand), ekspor **Poster Stand PNG HD**, unduh **QR SVG / PNG**, dan cetak langsung (`@media print`).
2. **Halaman Scan Review Pelanggan (`/r/{slug}`)**
   - Mobile-first dengan dua mode perilaku scan: **Halaman Review Interaktif** (rating 1–5 bintang + salin teks otomatis sebelum buka Google Review) atau **Direct Redirect Google**.
   - Terhubung via **Google Place ID** (`https://search.google.com/local/writereview?placeid=...`) maupun **Link Review langsung** (`https://g.page/r/.../review`).
3. **Sinkronisasi Ulasan Google & Rangkuman Keluh Kesah AI (`/reviews`)**
   - **Google Business Profile OAuth (Gratis Rp 0)** untuk menarik 100% ulasan resmi langsung dari akun Google Bisnis (mendukung multi-lokasi).
   - Alternatif provider: **Google Places API**, **SerpAPI**, serta **Impor Manual / Tempel Massal / Data Contoh**.
   - Analisis keluhan & pujian otomatis dengan **AI Gemini**, **OpenAI**, atau **Mesin Analisis Lokal (Gratis tanpa API key)**.
4. **Sistem 3 Channel Penjualan & Panel Admin (`/admin`)**
   - **Door-to-Door (1-QR Dinamis / Smart QR)**: Cetak stok kartu QR massal (`/admin/qr-cards` & `/admin/qr-cards/print`) lengkap dengan stiker PIN aktivasi. Sebelum diklaim, scan `/q/{code}` membuka form aktivasi 1 menit (`/activate/{code}`); setelah aktif, QR fisik yang sama otomatis mengarah ke halaman review toko.
   - **Marketplace Order Flow (`/admin/marketplace/create`)**: Input pesanan Shopee/Tokopedia/TikTok/WA, auto-buat akun + usaha + magic link klaim akun (`/claim-account/{token}`), opsional langsung ikat ke stok Smart QR.
   - **Web Self-Service Paywall**: Usaha buatan customer web mulai dalam status `unpaid` (preview watermark) hingga lunas via **Transfer Manual + Verifikasi Admin** atau **Midtrans Snap + Webhook**.
5. **Dashboard Analitik (`/dashboard`)**
   - Metrik total usaha, total scan QR, klik Google Review, conversion rate, rating resmi Google/internal, tren 14 hari, sorotan keluh kesah terbaru, dan daftar usaha responsif (mobile card + desktop table).

---

## Tech Stack

| Layer | Teknologi |
| --- | --- |
| **Backend** | PHP `^8.3`, Laravel `13.x`, Eloquent ORM |
| **Frontend** | Vue `3.5`, Inertia.js `v3`, Tailwind CSS `v4`, `lucide-vue-next` |
| **Database** | PostgreSQL (`pgsql`) |
| **QR Generator** | `bacon/bacon-qr-code` (vektor SVG & PNG) |
| **Build Tool** | Vite `8` (`@tailwindcss/vite`, `@vitejs/plugin-vue`) |
| **Testing** | PHPUnit `12` |

---

## Panduan Instalasi Lokal

### 1. Prasyarat
- PHP `>= 8.3` dengan ekstensi `pdo_pgsql`, `mbstring`, `openssl`, `xml`, `gd`/`imagick` (opsional untuk PNG server-side)
- Composer `2.x`
- Node.js `>= 20` & npm
- PostgreSQL `>= 14`

### 2. Setup Proyek & Database
```bash
# Install dependensi PHP & JS
composer install
npm install

# Salin konfigurasi environment & generate APP_KEY
cp .env.example .env
php artisan key:generate

# Buat database PostgreSQL
createdb google_review_qr
```

Sesuaikan kredensial PostgreSQL di `.env`:
```env
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=google_review_qr
DB_USERNAME=postgres
DB_PASSWORD=
```

### 3. Migrasi, Seeder & Symlink Storage
```bash
php artisan migrate --seed
php artisan storage:link
```

### 4. Jalankan Aplikasi
Mode production build:
```bash
npm run build
php artisan serve
```

Atau mode development (hot reload Vite + server Laravel):
```bash
composer run dev
```

Akses aplikasi di `http://127.0.0.1:8000`.

---

## Akun Demo & URL Uji Cepat

Setelah menjalankan `php artisan migrate --seed`:

- **Email (Admin / Staff)**: `demo@keluhkesah.my.id`
- **Password**: `password`
- **Landing Page**: `http://127.0.0.1:8000/`
- **Dashboard Owner**: `http://127.0.0.1:8000/dashboard`
- **Panel Penjualan & Stok QR (Staff/Admin)**: `http://127.0.0.1:8000/admin`
- **Contoh Halaman Scan Publik**: `http://127.0.0.1:8000/r/kopi-senja-nusantara`
- **Stok Smart QR Demo**: 6 kartu awal (`BATCH-STARTER-01`) tersedia di `/admin/qr-cards` untuk langsung mengetes alur scan `/q/KK-XXXXXX` -> aktivasi `/activate/KK-XXXXXX`.

---

## Menjalankan Pengujian

```bash
./vendor/bin/phpunit
# atau
php artisan test
```

Suite pengujian mencakup 5 file Feature Test + 1 Unit Test (**21 tests, 186 assertions**):
- `tests/Feature/GoogleReviewQrFlowTest.php` — Alur registrasi usaha, QR SVG/PNG, scan & feedback publik, mode direct/landing.
- `tests/Feature/GoogleReviewsAndInsightsTest.php` — Sync Google Places/SerpAPI, impor manual/massal, analisis keluh kesah lokal & AI.
- `tests/Feature/GoogleBusinessOAuthTest.php` — OAuth Google Business Profile, multi-lokasi, token refresh, disconnect.
- `tests/Feature/SalesChannelsFlowTest.php` — 3 channel penjualan: Smart QR aktivasi & PIN, order Marketplace + magic link klaim akun, paywall Web Self-Service + webhook pembayaran.

---

## Dokumentasi Lengkap

- **[Arsitektur, Database Schema & Service Layer](docs/ARCHITECTURE.md)** — Struktur folder, ERD & skema tabel PostgreSQL, peran user, service layer, dan keamanan.
- **[Alur Operasional, Integrasi, Routes & Variabel `.env`](docs/OPERATIONS_AND_FLOWS.md)** — Alur lengkap 3 channel sales, konfigurasi Google OAuth / AI / Midtrans, daftar lengkap route, dan panduan troubleshooting.
