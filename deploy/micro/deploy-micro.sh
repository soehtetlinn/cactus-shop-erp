#!/usr/bin/env bash
# (Re)start the micro stack on the VM. The cactus-shop:latest image must already be loaded
# (deploy/micro/ship-image.sh on the PC). Safe to run again after every image update.
set -euo pipefail
cd "$(dirname "$0")/../.."
COMPOSE="docker compose -f docker-compose.micro.yml --env-file .env.production"

[ -f .env.production ] || { echo "Missing .env.production - run: bash deploy/micro/init-env.sh <public-ip>"; exit 1; }
for k in APP_KEY APP_DOMAIN DB_PASSWORD DB_ROOT_PASSWORD REDIS_PASSWORD; do
  grep -qE "^$k=.+" .env.production || { echo "Fill in $k in .env.production"; exit 1; }
done
docker image inspect cactus-shop:latest >/dev/null || { echo "Image cactus-shop:latest not loaded - run ship-image.sh on the PC"; exit 1; }

$COMPOSE pull mysql redis caddy
$COMPOSE up -d --remove-orphans
$COMPOSE ps
echo
echo "App:  https://$(grep -E '^APP_DOMAIN=' .env.production | cut -d= -f2)/admin"
echo "First time only, create your Admin:  cd ~/cactus && $COMPOSE exec app php artisan shop:admin"
