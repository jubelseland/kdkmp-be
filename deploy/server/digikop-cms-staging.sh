#!/usr/bin/env bash
# Dipanggil GitHub Actions: /srv/platform/scripts/deploy/digikop-cms-staging.sh <commit-sha>
set -euo pipefail

SHA="${1:-}"
APP_DIR="/srv/platform/applications/staging/digikop-cms"
IMAGE="ghcr.io/jubelseland/digikop-cms:${SHA}"

if ! printf '%s' "$SHA" | grep -Eq '^[0-9a-f]{40}$'; then
  echo "INVALID_SHA"
  exit 1
fi

cd "$APP_DIR"

compose() {
  docker compose --env-file .deploy.env -f compose.yml "$@"
}

echo "=== DEPLOY DIGIKOP CMS STAGING ==="
echo "SHA=$SHA"

docker pull "$IMAGE"

previous="$(cat .deploy.env 2>/dev/null || true)"
printf 'APP_IMAGE=%s\n' "$IMAGE" > .deploy.env
chmod 600 .deploy.env

restore_previous() {
  if [ -n "$previous" ]; then
    printf '%s\n' "$previous" > .deploy.env
  fi
}

compose config >/dev/null

echo "=== RUN MIGRATIONS ==="
if ! compose run --rm --no-deps app php artisan migrate --isolated --force; then
  restore_previous
  echo "MIGRATION_FAILED"
  exit 1
fi

echo "=== START APPLICATION ==="
compose up -d --remove-orphans

echo "=== VERIFY APP HEALTH ==="
status=""
for _ in $(seq 1 90); do
  status="$(docker inspect digikop-cms-staging --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' 2>/dev/null || true)"
  [ "$status" = "healthy" ] && break
  sleep 2
done

if [ "$status" != "healthy" ]; then
  echo "APP_HEALTH_FAILED"
  docker logs --tail 100 digikop-cms-staging || true
  if [ -n "$previous" ]; then
    echo "Kembali ke versi sebelumnya. Migrasi database TIDAK dibatalkan."
    restore_previous
    compose up -d --remove-orphans
  fi
  exit 1
fi

for container in digikop-cms-queue-staging digikop-cms-scheduler-staging; do
  if [ "$(docker inspect "$container" --format '{{.State.Status}}')" != "running" ]; then
    echo "$container=FAILED"
    exit 1
  fi
done

compose ps
echo "STAGING_DEPLOY_OK"
