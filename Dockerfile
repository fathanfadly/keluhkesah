# Stage 1: Build frontend assets (Vue 3 + Inertia + Tailwind CSS v4)
FROM node:22-alpine AS frontend
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY public ./public
COPY vite.config.js ./
RUN npm run build

# Stage 2: Production PHP 8.4 + Nginx (optimized for Coolify on Ubuntu VPS)
FROM serversideup/php:8.4-fpm-nginx

USER root

# Install PostgreSQL PDO extension (gd, intl, zip, opcache, bcmath already included)
RUN install-php-extensions pdo_pgsql pgsql

WORKDIR /var/www/html

# Copy application source
COPY --chown=www-data:www-data . .

# Copy compiled Vite assets from Stage 1
COPY --from=frontend --chown=www-data:www-data /app/public/build ./public/build

# Ensure all required Laravel writable directories exist
RUN mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwx storage bootstrap/cache

# Install PHP production dependencies
USER www-data
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Runtime configuration for Laravel + QR/Background uploads + Coolify autorun
ENV APP_ENV=production \
    APP_DEBUG=false \
    PHP_OPCACHE_ENABLE=1 \
    PHP_MEMORY_LIMIT=256M \
    PHP_UPLOAD_MAX_FILESIZE=10M \
    PHP_POST_MAX_SIZE=12M \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_STORAGE_LINK=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_CONFIG_CACHE=true \
    AUTORUN_LARAVEL_ROUTE_CACHE=true \
    AUTORUN_LARAVEL_VIEW_CACHE=true \
    HEALTHCHECK_PATH=/up

EXPOSE 8080
