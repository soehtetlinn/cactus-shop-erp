#!/usr/bin/env bash
# Run on the PC (Git Bash), from anywhere. Builds the amd64 prod image here (the 1 GB VM cannot build it),
# streams it to the micro VM and copies the few config files the VM needs into ~/cactus. No secrets are copied.
#   bash deploy/micro/ship-image.sh <public-ip> [--no-build]
set -euo pipefail
cd "$(dirname "$0")/../.."
IP="${1:?usage: ship-image.sh <public-ip> [--no-build]}"
KEY="${SSH_KEY:-$HOME/.ssh/oracle_cactus}"
SSH="ssh -i $KEY -o StrictHostKeyChecking=accept-new ubuntu@$IP"

if [ "${2:-}" != "--no-build" ]; then
  docker build --platform linux/amd64 -f docker/prod/Dockerfile -t cactus-shop:latest .
fi

echo "==> Copying config and scripts to ~/cactus"
$SSH 'mkdir -p ~/cactus/docker/prod ~/cactus/deploy/micro'
scp -i "$KEY" docker-compose.micro.yml .env.production.example "ubuntu@$IP:cactus/"
scp -i "$KEY" docker/prod/Caddyfile.micro "ubuntu@$IP:cactus/docker/prod/"
scp -i "$KEY" deploy/micro/*.sh "ubuntu@$IP:cactus/deploy/micro/"

echo "==> Streaming image (docker save | gzip | ssh docker load)"
docker save cactus-shop:latest | gzip -1 | $SSH 'gunzip | docker load'
$SSH 'docker image prune -f >/dev/null'
echo "Image loaded on $IP"
