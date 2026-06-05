## Dockerfile khusus VPS/GitHub Actions (GHCR)
## - Tidak bergantung registry internal
## - Build vendor + asset di tahap build, runtime hanya menjalankan Nginx + PHP-FPM

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
  --no-dev \
  --no-interaction \
  --no-progress \
  --prefer-dist \
  --optimize-autoloader

FROM node:20-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci
COPY resources/ resources/
COPY vite.config.* postcss.config.* tailwind.config.* ./
COPY public/ public/
RUN npm run build

FROM alpine:3.20 AS runtime

WORKDIR /var/www/html

RUN apk add --no-cache \
  nginx \
  supervisor \
  curl \
  nodejs \
  npm \
  php83 \
  php83-fpm \
  php83-ctype \
  php83-curl \
  php83-dom \
  php83-fileinfo \
  php83-gd \
  php83-intl \
  php83-mbstring \
  php83-openssl \
  php83-pdo \
  php83-pdo_mysql \
  php83-session \
  php83-simplexml \
  php83-tokenizer \
  php83-xml \
  php83-xmlwriter \
  php83-zip \
  mariadb-client \
  mariadb-connector-c

COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/fpm-pool.conf /etc/php83/php-fpm.d/www.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

COPY . /var/www/html
COPY --from=vendor /app/vendor /var/www/html/vendor
COPY --from=assets /app/public/build /var/www/html/public/build

RUN mkdir -p /var/www/html/storage /var/www/html/bootstrap/cache && \
    chown -R nginx:nginx /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 8080

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

HEALTHCHECK --timeout=10s CMD curl --silent --fail http://127.0.0.1:8080/fpm-ping

