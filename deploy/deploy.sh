#!/usr/bin/env bash
set -euo pipefail

# Zero-drama update & deploy script for native Ubuntu VPS
# Usage: cd /var/www/keluhkesah && bash deploy/deploy.sh

APP_DIR="${APP_DIR:-/var/www/keluhkesah}"
BRANCH="${BRANCH:-main}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"

cd "$APP_DIR"

echo "==> [1/6] Pulling latest code from branch '$BRANCH'..."
git pull origin "$BRANCH"

echo "==> [2/6] Installing Composer production dependencies..."
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

echo "==> [3/6] Building frontend assets (Vite)..."
npm ci
npm run build

echo "==> [4/6] Running database migrations & storage symlink..."
php artisan migrate --force
php artisan storage:link || true

echo "==> [5/6] Refreshing Laravel caches..."
php artisan optimize:clear
php artisan optimize

echo "==> [6/6] Ensuring permissions & reloading PHP-FPM..."
chmod -R ug+rwx storage bootstrap/cache
if command -v systemctl >/dev/null 2>&1; then
    sudo systemctl reload "$PHP_FPM_SERVICE" || true
fi

echo "✅ Deploy selesai! Cek https://keluhkesah.my.id/up"
