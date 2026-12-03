#!/usr/bin/env bash
# Build and (re)start the whole stack. Safe to run again for every update.
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE="docker compose -f docker-compose.prod.yml --env-file .env.production"

[ -f .env.production ] || { echo "Missing .env.production (copy .env.production.example and fill it in)"; exit 1; }
for k in APP_KEY APP_DOMAIN N8N_DOMAIN DB_PASSWORD DB_ROOT_PASSWORD REDIS_PASSWORD N8N_ENCRYPTION_KEY; do
  grep -qE "^$k=.+" .env.production || { echo "Fill in $k in .env.production"; exit 1; }
done

if [ -d .git ]; then git pull --ff-only; fi

$COMPOSE build --pull app
$COMPOSE up -d --remove-orphans
$COMPOSE ps
echo
echo "App:  https://$(grep -E '^APP_DOMAIN=' .env.production | cut -d= -f2)/admin"
echo "n8n:  https://$(grep -E '^N8N_DOMAIN=' .env.production | cut -d= -f2)/"
echo "First time only, create your Admin:  $COMPOSE exec app php artisan shop:admin"
