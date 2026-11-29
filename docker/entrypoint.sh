#!/bin/sh
# Entrypoint image staging VPS (deploy/Dockerfile). Tidak dipakai image GitLab (supervisord).
# Wajib menjalankan "$@" agar service queue/scheduler di compose menjalankan perintahnya sendiri.

mkdir -p storage/app/public storage/fonts storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache

# Hanya folder yang ditulis app (storage/keys di-mount read-only)
chown -R www-data:www-data storage/app storage/fonts storage/framework storage/logs bootstrap/cache
chmod -R ug+rwX storage/app storage/fonts storage/framework storage/logs bootstrap/cache

su-exec www-data php artisan config:cache || exit 1
su-exec www-data php artisan route:cache || exit 1
su-exec www-data php artisan view:cache || exit 1
su-exec www-data php artisan event:cache || exit 1
su-exec www-data php artisan filament:optimize || exit 1

if [ "$#" -gt 0 ]; then
    exec su-exec www-data "$@"
fi

php-fpm -D
exec nginx -g "daemon off;"
