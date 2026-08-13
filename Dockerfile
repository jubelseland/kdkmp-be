# syntax=docker/dockerfile:1.7

FROM php:8.3-fpm-alpine

WORKDIR /var/www/html

ENV APP_ENV=production \
    APP_DEBUG=false \
    COMPOSER_ALLOW_SUPERUSER=1

USER root

# Runtime packages + temporary PHP extension build dependencies.
RUN apk add --no-cache \
        nginx \
        supervisor \
        curl \
        git \
        unzip \
        mariadb-client \
        nodejs \
        npm \
        icu-libs \
        libzip \
        libpng \
        libjpeg-turbo \
        freetype \
        libxml2 \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libxml2-dev \
        oniguruma-dev \
        curl-dev \
        linux-headers \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        curl \
        dom \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_mysql \
        simplexml \
        sockets \
        xml \
        xmlreader \
        xmlwriter \
        zip \
    && apk del .build-deps

# Composer only needed during image build.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-kdkmp.conf
COPY docker/supervisord.conf /etc/supervisord.conf

COPY . /var/www/html

# Composer credentials are supplied only through BuildKit secret.
RUN --mount=type=secret,id=composer_auth \
    if [ -s /run/secrets/composer_auth ]; then \
        export COMPOSER_AUTH="$(cat /run/secrets/composer_auth)"; \
    fi \
    && composer install \
        --no-dev \
        --prefer-dist \
        --no-interaction \
        --no-progress \
        --optimize-autoloader

# Deterministic frontend build from package-lock.json.
RUN npm ci --include=optional \
    && npm run build \
    && rm -rf node_modules \
    && apk del nodejs npm \
    && rm -f /usr/local/bin/composer

# Laravel runtime writable directories.
RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /run/nginx \
    && chown -R www-data:www-data \
        storage \
        bootstrap/cache \
    && chmod -R ug+rwX \
        storage \
        bootstrap/cache

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl --fail --silent http://127.0.0.1:8080/up >/dev/null || exit 1

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]