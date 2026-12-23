FROM 10.25.255.133:5000/php8.4.27-alpine-nginx:latest

## Image untuk server GitLab (dev & production pemerintah).
## Staging VPS (GitHub) memakai deploy/Dockerfile.
## .env disalin oleh CI ke build context sebelum docker build, sehingga cache config
## bisa dibangun saat build.

# Install PHP extensions, git, npm, and netcat for database connection check
USER root
RUN ln -sf /dev/stdout /var/log/nginx/access.log && \
    ln -sf /dev/stderr /var/log/nginx/error.log

# php84-opcache: cache bytecode PHP (no-op bila sudah terpasang di image dasar).
# php84-gd dan php84-exif: kompresi foto upload (App\Services\ImageCompressor).
RUN apk add --no-cache php84-intl php84-pdo_mysql php84-opcache php84-gd php84-exif git nodejs npm mariadb-client mariadb-connector-c
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/fpm-pool.conf /etc/php84/php-fpm.d/www.conf
COPY docker/php.ini /etc/php84/conf.d/zz-app.ini
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

USER aptika

COPY --chown=aptika:aptika . /var/www/html

# Install dependencies (tanpa paket dev, autoload dioptimasi)
RUN cd /var/www/html && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist

# Install npm dependencies sesuai package-lock.json, build aset, lalu buang node_modules
RUN cd /var/www/html && npm ci && npm run build && rm -rf node_modules

# Cache config, route, view, event, komponen Filament, dan ikon Blade
RUN cd /var/www/html && php artisan optimize && php artisan filament:optimize

# Docker will be accessible on port 8080
EXPOSE 8080

# Let supervisord start nginx & php-fpm
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

# Configure a healthcheck to validate that everything is up & running
HEALTHCHECK --timeout=10s CMD curl --silent --fail http://127.0.0.1:8080/fpm-ping
