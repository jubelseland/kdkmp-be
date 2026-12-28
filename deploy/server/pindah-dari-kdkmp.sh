#!/usr/bin/env bash
# Sekali jalan di VPS (sebagai root): menyalin setup kdkmp-cms-staging menjadi digikop-cms-staging.
# Setup lama tidak diubah dan tidak dihapus, kecuali bucket yang mendapat nama tambahan.
# Letakkan compose.yml di folder yang sama dengan skrip ini.
set -euo pipefail

SOURCE_DIR="$(cd "$(dirname "$0")" && pwd)"
CONFIG=/srv/platform/config/staging/applications
APP_DIR=/srv/platform/applications/staging/digikop-cms
NAME=digikop_cms_staging
OLD_ENV="$CONFIG/kdkmp-cms.env"
NEW_ENV="$CONFIG/digikop-cms.env"

[ -f "$OLD_ENV" ] || { echo "Tidak ada $OLD_ENV"; exit 1; }
[ -f "$SOURCE_DIR/compose.yml" ] || { echo "compose.yml belum ada di $SOURCE_DIR"; exit 1; }
[ ! -e "$NEW_ENV" ] || { echo "$NEW_ENV sudah ada, skrip ini pernah dijalankan."; exit 1; }

old_db="$(sed -n 's/^DB_DATABASE=//p' "$OLD_ENV" | tr -d "\"'\r")"
[ -n "$old_db" ] || { echo "DB_DATABASE tidak ditemukan di $OLD_ENV"; exit 1; }

read -rsp "Kata sandi root mysql-central-staging: " MYSQL_PWD
echo
export MYSQL_PWD

mysql_root() {
  docker exec -i -e MYSQL_PWD mysql-central-staging mysql -uroot "$@"
}

tables="$(mysql_root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$NAME'")"
[ "$tables" = "0" ] || { echo "Database $NAME sudah berisi tabel."; exit 1; }

password="$(openssl rand -hex 24)"
mysql_root <<SQL
CREATE DATABASE IF NOT EXISTS $NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$NAME'@'%' IDENTIFIED BY '$password';
ALTER USER '$NAME'@'%' IDENTIFIED BY '$password';
GRANT ALL PRIVILEGES ON $NAME.* TO '$NAME'@'%';
SQL

mkdir -p /srv/platform/backups/digikop-cms
backup="/srv/platform/backups/digikop-cms/dari-kdkmp-$(date +%Y%m%d-%H%M%S).sql"
docker exec -e MYSQL_PWD mysql-central-staging \
  mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces --set-gtid-purged=OFF "$old_db" > "$backup"
chmod 600 "$backup"
mysql_root "$NAME" < "$backup"
echo "Database disalin: $old_db -> $NAME (cadangan: $backup)"

docker exec garage-central-staging /garage bucket alias kdkmp-cms-staging digikop-cms-staging

cp -p "$OLD_ENV" "$NEW_ENV"
cp -a "$CONFIG/kdkmp-cms.keys" "$CONFIG/digikop-cms.keys"

set_env() {
  sed -i "/^$1=/d" "$NEW_ENV"
  printf '%s=%s\n' "$1" "$2" >> "$NEW_ENV"
}
[ -z "$(tail -c1 "$NEW_ENV")" ] || echo >> "$NEW_ENV"
set_env APP_BRAND digikop
set_env APP_NAME '"DIGIKOP KORPRI Banten"'
set_env DB_DATABASE "$NAME"
set_env DB_USERNAME "$NAME"
set_env DB_PASSWORD "$password"
set_env AWS_BUCKET digikop-cms-staging
set_env REDIS_PREFIX "${NAME}_"
set_env CACHE_PREFIX "${NAME}_cache_"

for volume in storage logs; do
  docker volume create "digikop-cms-staging-$volume" >/dev/null
  docker run --rm \
    -v "kdkmp-cms-staging-$volume:/from:ro" \
    -v "digikop-cms-staging-$volume:/to" \
    alpine cp -a /from/. /to/
done

mkdir -p "$APP_DIR"
cp "$SOURCE_DIR/compose.yml" "$APP_DIR/compose.yml"
install -m 755 "$SOURCE_DIR/digikop-cms-staging.sh" /srv/platform/scripts/deploy/digikop-cms-staging.sh

echo "Selesai. Lanjutkan dengan deploy dari GitHub."
