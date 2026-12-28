#!/usr/bin/env bash
# Skrip deploy server dev DIGIKOP, dipanggil GitHub Actions lewat SSH: digikop-cms-dev.sh <commit-sha>
# Pasang di /srv/platform/scripts/deploy/ dan isi variable DEPLOY_SCRIPT dengan path tersebut.
set -euo pipefail

APP_DIR="${APP_DIR:-/srv/platform/apps/digikop-cms-dev}"
KEEP_BACKUPS=7

sha="${1:-}"
if [[ ! "$sha" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Pakai: $0 <commit-sha 40 karakter>" >&2
    exit 64
fi

cd "$APP_DIR"
for file in compose.yml .env app.env; do
    [[ -f "$file" ]] || { echo "Berkas $APP_DIR/$file belum ada." >&2; exit 1; }
done
mkdir -p keys backups

exec 9>.deploy.lock
flock -n 9 || { echo "Deploy lain sedang berjalan." >&2; exit 1; }

previous="$(sed -n 's/^IMAGE_TAG=//p' .env)"

set_tag() {
    if grep -q '^IMAGE_TAG=' .env; then
        sed -i "s/^IMAGE_TAG=.*/IMAGE_TAG=$1/" .env
    else
        printf 'IMAGE_TAG=%s\n' "$1" >> .env
    fi
}

start_app() {
    docker compose up -d --wait --wait-timeout 240 app
    docker compose up -d queue scheduler
}

set_tag "$sha"
if ! docker compose pull app; then
    set_tag "$previous"
    exit 1
fi

docker compose up -d --wait --wait-timeout 240 db redis
docker compose up -d minio
docker compose run --rm minio-init

backup="backups/$(date +%Y%m%d-%H%M%S)-${sha:0:8}.sql.gz"
docker compose exec -T db sh -c \
    'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --no-tablespaces "$MYSQL_DATABASE"' \
    | gzip > "$backup"
ls -1t backups/*.sql.gz | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm --

if ! docker compose run --rm app php artisan migrate --force; then
    set_tag "$previous"
    echo "Migrasi gagal. Versi lama tetap berjalan; cadangan database: $APP_DIR/$backup" >&2
    exit 1
fi

if ! start_app; then
    docker compose logs --tail 80 app >&2 || true
    if [[ -n "$previous" ]]; then
        echo "Versi baru tidak sehat, kembali ke $previous. Migrasi database TIDAK dibatalkan." >&2
        set_tag "$previous"
        start_app
    fi
    exit 1
fi

docker image prune -f --filter "until=168h" >/dev/null
echo "Deploy selesai: $sha"
