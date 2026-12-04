# Panduan Deploy `keluhkesah.my.id` ke VPS Ubuntu 24.04

Panduan ini menyiapkan **Keluh Kesah** (Laravel 13 + Vue 3/Inertia + PostgreSQL) agar live di `https://keluhkesah.my.id` dengan SSL HTTPS aktif — syarat wajib agar **barcode Smart QR Door-to-Door** dan **kamera scanner HP** bekerja normal di lapangan.

---

## Langkah 0: Arahkan DNS Domain `keluhkesah.my.id` ke IP VPS

Masuk ke panel DNS registrar domain Anda (Niagahoster / Rumahweb / DomaiNesia / Cloudflare) lalu tambahkan 2 record berikut:

| Type | Name / Host | Value / Target | TTL |
|------|-------------|----------------|-----|
| `A` | `@` | `<IP_PUBLIC_VPS_ANDA>` | Auto / 300 |
| `A` | `www` | `<IP_PUBLIC_VPS_ANDA>` | Auto / 300 |

*(Jika pakai Cloudflare, saat setup SSL pertama kali set proxy ke **DNS Only / awan abu-abu** dulu sampai sertifikat HTTPS terbit, baru boleh di-proxied bila perlu).*

---

## Pilih Jalur Deploy

- **Jalur A — Coolify (Paling Praktis, Rekomendasi):** Database PostgreSQL, auto-SSL, dan auto-deploy dari GitHub tinggal klik di web panel. Project ini sudah dilengkapi [`Dockerfile`](../Dockerfile).
- **Jalur B — Native Nginx + PHP 8.4 + PostgreSQL:** Tanpa Docker, langsung di Ubuntu 24.04 menggunakan [`deploy/nginx-keluhkesah.conf`](../deploy/nginx-keluhkesah.conf) & [`deploy/deploy.sh`](../deploy/deploy.sh).

---

## Jalur A: Deploy via Coolify (Docker — Paling Praktis)

### 1. Push Project ke GitHub (Private Repo)
Dari folder `/Users/fatanfdly/googlereview` di Mac Anda:
```bash
git init
git add .
git commit -m "Initial production release Keluh Kesah"
git branch -M main
git remote add origin https://github.com/<username-anda>/keluhkesah.git
git push -u origin main
```

### 2. Install Coolify di VPS Ubuntu 24.04
SSH ke VPS Anda (`ssh root@<IP_VPS>`) lalu jalankan 1 perintah resmi Coolify:
```bash
curl -fsSL https://cdn.coollabs.io/coolify/install.sh | bash
```
Buka dashboard Coolify di `http://<IP_VPS>:8000` dan buat akun admin Coolify.

### 3. Buat Database PostgreSQL di Coolify
1. Masuk **Projects → New Project** (beri nama `Keluh Kesah`).
2. **+ New Resource → Database → PostgreSQL 16**.
3. Klik **Start**, lalu catat kredensial internal (`DB_HOST`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).

### 4. Deploy Aplikasi dari GitHub
1. **+ New Resource → Private Repository (GitHub App)** → pilih repo `keluhkesah`, branch `main`.
2. **Build Pack:** pilih **`Dockerfile`** (otomatis membaca `Dockerfile` di root repo).
3. **Ports Exposes:** isi **`8080`**.
4. **Domains:** isi **`https://keluhkesah.my.id`** (Coolify otomatis menerbitkan SSL Let's Encrypt).
5. **Persistent Storage (WAJIB agar upload logo & background Stand QR tidak hilang saat redeploy):**
   - Masuk tab **Storages → + Add Volume**:
   - Name: `keluhkesah-public-storage`
   - Destination Path: `/var/www/html/storage/app/public`
6. **Environment Variables** (tab **Environment Variables**, isi nilai berikut):
   ```env
   APP_NAME="Keluh Kesah"
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=base64:<GENERATE_DI_BAWAH>
   APP_URL=https://keluhkesah.my.id
   APP_LOCALE=id
   SESSION_DRIVER=database
   SESSION_SECURE_COOKIE=true
   CACHE_STORE=database
   QUEUE_CONNECTION=database

   DB_CONNECTION=pgsql
   DB_HOST=<host-postgres-coolify>
   DB_PORT=5432
   DB_DATABASE=<nama-db>
   DB_USERNAME=<user-db>
   DB_PASSWORD=<password-db>

   SALES_WEB_PAYWALL_ENABLED=true
   SALES_REQUIRE_ACTIVATION_PIN=false
   SALES_PLAN_DIGITAL_PRICE=49000
   SALES_PLAN_ACRYLIC_PRICE=99000
   PAYMENT_GATEWAY_DRIVER=manual
   SALES_BANK_NAME="BCA"
   SALES_BANK_ACCOUNT="1234567890"
   SALES_BANK_HOLDER="Keluh Kesah Digital"
   SALES_WHATSAPP_ADMIN="6281234567890"
   ```
   > Untuk membuat `APP_KEY` baru, jalankan di Mac Anda: `php artisan key:generate --show`, lalu tempel hasilnya.
7. Klik **Deploy**. Migrasi database (`php artisan migrate --force`) dan `storage:link` berjalan otomatis saat container start!

---

## Jalur B: Deploy Native di VPS Ubuntu 24.04 (Nginx + PHP 8.4 + PostgreSQL)

### 1. Update Server & Install Paket Dasar
SSH ke VPS (`ssh root@<IP_VPS>`):
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip nginx postgresql postgresql-contrib certbot python3-certbot-nginx

# Tambah PPA PHP 8.4 (Laravel 13 butuh PHP >= 8.3)
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
sudo apt install -y php8.4-fpm php8.4-cli php8.4-pgsql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-gd php8.4-intl

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install Node.js 22 (untuk npm run build)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
```

### 2. Buat Database PostgreSQL
```bash
sudo -u postgres psql <<'SQL'
CREATE USER keluhkesah WITH PASSWORD 'GANTI_PASSWORD_KUAT_DISINI';
CREATE DATABASE keluhkesah_prod OWNER keluhkesah;
\q
SQL
```

### 3. Clone Repo & Siapkan `.env`
```bash
sudo mkdir -p /var/www/keluhkesah
sudo chown -R $USER:www-data /var/www/keluhkesah
git clone https://github.com/<username-anda>/keluhkesah.git /var/www/keluhkesah
cd /var/www/keluhkesah

cp .env.example .env
nano .env
```
Sesuaikan nilai wajib di `.env`:
```env
APP_NAME="Keluh Kesah"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://keluhkesah.my.id
SESSION_SECURE_COOKIE=true

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=keluhkesah_prod
DB_USERNAME=keluhkesah
DB_PASSWORD=GANTI_PASSWORD_KUAT_DISINI

SALES_REQUIRE_ACTIVATION_PIN=false
SALES_WHATSAPP_ADMIN="628xxxxxxxxxx"
```

### 4. Build, Migrate & Set Permission
```bash
cd /var/www/keluhkesah
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate
php artisan migrate --force
php artisan storage:link
php artisan optimize

sudo chown -R www-data:www-data /var/www/keluhkesah/storage /var/www/keluhkesah/bootstrap/cache
sudo chmod -R 775 /var/www/keluhkesah/storage /var/www/keluhkesah/bootstrap/cache
```

### 5. Naikkan Limit Upload PHP (untuk Background Stand QR)
```bash
sudo sed -i 's/upload_max_filesize = .*/upload_max_filesize = 10M/' /etc/php/8.4/fpm/php.ini
sudo sed -i 's/post_max_size = .*/post_max_size = 12M/' /etc/php/8.4/fpm/php.ini
sudo systemctl restart php8.4-fpm
```

### 6. Pasang Nginx Config & Aktifkan SSL HTTPS
```bash
sudo cp /var/www/keluhkesah/deploy/nginx-keluhkesah.conf /etc/nginx/sites-available/keluhkesah.my.id
sudo ln -sf /etc/nginx/sites-available/keluhkesah.my.id /etc/nginx/sites-enabled/keluhkesah.my.id
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

# Terbitkan sertifikat SSL HTTPS otomatis (Gratis Let's Encrypt)
sudo certbot --nginx -d keluhkesah.my.id -d www.keluhkesah.my.id
```

### 7. Update Kode di Masa Depan (1 Perintah)
```bash
cd /var/www/keluhkesah && bash deploy/deploy.sh
```

---

## Langkah Akhir (Setelah Live di `https://keluhkesah.my.id`)

### 1. Buat Akun Admin Pertama
Jalankan lewat terminal VPS (atau tab **Terminal** di Coolify):
```bash
php artisan tinker --execute="App\Models\User::create(['name' => 'Admin Keluh Kesah', 'email' => 'admin@keluhkesah.my.id', 'password' => 'GANTI_PASSWORD_ADMIN', 'role' => 'admin']);"
```

### 2. Verifikasi Wajib Sebelum Cetak Batch Kartu Fisik Door-to-Door
1. Cek healthcheck: buka `https://keluhkesah.my.id/up` (harus hijau / 200 OK).
2. Login sebagai Admin di `https://keluhkesah.my.id/login` → otomatis mendarat di `/admin`.
3. Masuk **Stok QR (`/admin/qr-cards`)** → buat 1 batch uji coba → klik preview QR → cek URL di bawah QR sudah `https://keluhkesah.my.id/q/KK-XXXXXX`.
4. Scan QR tersebut dari **kamera bawaan HP** maupun tombol **Scan QR** di navbar Admin → pastikan halaman aktivasi langsung terbuka.
5. Aktifkan 1 toko uji → tes kirim link klaim ke WhatsApp → buka link klaim di HP lain (mode incognito) untuk memastikan customer bisa buat password dan masuk ke **Dashboard Customer (`/dashboard`)**.
