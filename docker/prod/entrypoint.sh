#!/bin/sh
# Runs before every container role (app / queue / scheduler).
set -e
cd /app

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY is empty. Generate one with: docker compose -f docker-compose.prod.yml run --rm app php artisan key:generate --show" >&2
  exit 1
fi

php artisan optimize >/dev/null
php artisan filament:optimize >/dev/null 2>&1 || true

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  # Wait for MySQL, then migrate and make sure the base data and roles exist.
  i=0
  until php artisan db:show >/dev/null 2>&1; do
    i=$((i+1)); [ "$i" -gt 30 ] && echo "Database not reachable" >&2 && exit 1
    sleep 2
  done
  php artisan migrate --force
  php artisan db:seed --force
fi

exec "$@"
