#!/usr/bin/env bash
# Run on the PC (Git Bash) right after the micro VM exists: the whole tested deploy, unattended.
#   bash deploy/micro/auto-deploy.sh <public-ip>
# Steps: wait for SSH -> server-setup-micro.sh -> copy config + stream the PC-built image -> init-env.sh (secrets made
# on the VM, never printed) -> deploy-micro.sh (migrations + seeders run in the app container) -> HTTPS check -> RAM.
# Stops at the first failing step (set -e); every step is safe to run again by hand.
set -euo pipefail
cd "$(dirname "$0")/../.."
IP="${1:?usage: auto-deploy.sh <public-ip>}"
KEY="${SSH_KEY:-$HOME/.ssh/oracle_cactus}"
OPTS="-i $KEY -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15 -o ServerAliveInterval=30"
SSH="ssh $OPTS ubuntu@$IP"
DOMAIN="erp.$(echo "$IP" | tr . -).sslip.io"
COMPOSE="docker compose -f docker-compose.micro.yml --env-file .env.production"
step() { echo "[$(date '+%F %T')] == $*"; }

step "waiting for SSH on $IP"
for i in $(seq 1 60); do $SSH true 2>/dev/null && break; [ "$i" = 60 ] && { echo "SSH not reachable after 10 min"; exit 1; }; sleep 10; done

step "server setup (swap, upgrades, key-only SSH, iptables 80/443, Docker)"
scp $OPTS deploy/micro/server-setup-micro.sh "ubuntu@$IP:"
$SSH "sed -i 's/\r$//' server-setup-micro.sh && bash server-setup-micro.sh"

step "local image check"
docker image inspect cactus-shop:latest >/dev/null 2>&1 || docker build --platform linux/amd64 -f docker/prod/Dockerfile -t cactus-shop:latest .

step "copy config + stream image"
bash deploy/micro/ship-image.sh "$IP" --no-build
$SSH "cd ~/cactus && sed -i 's/\r$//' deploy/micro/*.sh docker-compose.micro.yml .env.production.example docker/prod/Caddyfile.micro"

step "init .env.production on the VM (secrets not shown)"
$SSH "cd ~/cactus && bash deploy/micro/init-env.sh $IP"

step "start the stack (migrations + seeders run in the app container)"
$SSH "cd ~/cactus && bash deploy/micro/deploy-micro.sh"

step "waiting for the app to be healthy"
for i in $(seq 1 40); do
  state=$($SSH "docker inspect -f '{{.State.Health.Status}}' \$(cd ~/cactus && $COMPOSE ps -q app)" 2>/dev/null || true)
  [ "$state" = healthy ] && break
  [ "$i" = 40 ] && { echo "app not healthy after 10 min"; $SSH "cd ~/cactus && $COMPOSE logs --tail 40 app"; exit 1; }
  sleep 15
done
$SSH "cd ~/cactus && $COMPOSE exec -T app php artisan migrate:status | tail -3"

step "HTTPS check https://$DOMAIN/admin/login (valid certificate required)"
for i in $(seq 1 40); do
  code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "https://$DOMAIN/admin/login" || true)
  [ "$code" = 200 ] && break
  [ "$i" = 40 ] && { echo "HTTPS check failed (last code $code)"; $SSH "cd ~/cactus && $COMPOSE logs --tail 30 caddy"; exit 1; }
  sleep 15
done
echo "HTTPS OK: https://$DOMAIN/admin/login -> 200"

step "RAM"
$SSH "free -m; docker stats --no-stream --format '{{.Name}} {{.MemUsage}}'"

echo
echo "DEPLOYED https://$DOMAIN/admin"
echo "ssh -i C:\\Users\\dell\\.ssh\\oracle_cactus ubuntu@$IP"
echo "Create the Admin:  cd ~/cactus && $COMPOSE exec app php artisan shop:admin"
