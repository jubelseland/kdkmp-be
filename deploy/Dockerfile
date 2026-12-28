# syntax=docker/dockerfile:1.7

## Image staging VPS (GitHub Actions → GHCR → /srv/platform).
## Mengikuti "Runbook: Deploy Aplikasi Laravel ke VPS Jubelse".
## Server GitLab (dev/prod pemerintah) TIDAK memakai file ini, tetapi ./Dockerfile.
## Ignore-file khusus: deploy/Dockerfile.dockerignore (tanpa .env dan private key).

# Stage 1: Composer (tanpa paket dev, autoload dioptimasi)
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# Stage 2: Frontend (Vite butuh vendor untuk CSS Flux & tema Filament)
FROM node:22-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# Stage 3: Runtime (PHP-FPM + Nginx di port 8080)
FROM php:8.4-fpm-alpine AS runtime

COPY --from=ghcr.io/mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# Dipisah per layer agar build ulang tidak mengunduh semuanya lagi bila jaringan putus di tengah jalan.
RUN apk add --no-cache nginx su-exec curl mariadb-client

RUN install-php-extensions bcmath exif gd intl opcache pcntl pdo_mysql sockets zip

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build

# DIGIKOP melayani robots.txt lewat aplikasi; berkas statis bawaan akan menutupi route itu.
RUN rm -f public/robots.txt

RUN php artisan package:discover --ansi

COPY deploy/nginx.conf /etc/nginx/nginx.conf
COPY docker/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-kdkmp.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p storage/app/public storage/keys storage/fonts storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

ARG APP_REVISION=unknown
LABEL org.opencontainers.image.revision=${APP_REVISION}

EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=5s --start-period=40s --retries=5 \
    CMD curl --fail --silent http://127.0.0.1:8080/up >/dev/null || exit 1

ENTRYPOINT ["entrypoint.sh"]
