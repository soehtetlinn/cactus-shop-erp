#!/usr/bin/env bash
# Creates .env.production on the micro VM from .env.production.example with fresh random secrets.
# Secrets are generated here on the server only and never printed. Does nothing if .env.production exists.
#   bash deploy/micro/init-env.sh <public-ip>
set -euo pipefail
cd "$(dirname "$0")/../.."
IP="${1:?usage: init-env.sh <public-ip>}"
ENV=.env.production

if [ -f "$ENV" ]; then echo "$ENV already exists - left unchanged"; exit 0; fi

umask 077
cp .env.production.example "$ENV"
chmod 600 "$ENV"

DOMAIN="erp.$(echo "$IP" | tr . -).sslip.io"
set_kv() { # key value  (value must not contain '|')
  if grep -q "^$1=" "$ENV"; then sed -i "s|^$1=.*|$1=$2|" "$ENV"; else echo "$1=$2" >> "$ENV"; fi
}
rand() { openssl rand -hex 24; }

set_kv APP_DOMAIN "$DOMAIN"
set_kv APP_URL "https://$DOMAIN"
set_kv APP_ENV production
set_kv APP_DEBUG false
set_kv APP_KEY "base64:$(openssl rand -base64 32)"
set_kv DB_PASSWORD "$(rand)"
set_kv DB_ROOT_PASSWORD "$(rand)"
set_kv REDIS_PASSWORD "$(rand)"
set_kv SOURCING_API_TOKEN "$(openssl rand -hex 32)"
set_kv TELEGRAM_WEBHOOK_SECRET "$(openssl rand -hex 32)"
set_kv GOOGLE_REDIRECT_URI "https://$DOMAIN/auth/google/callback"

echo "Wrote $ENV (chmod 600) for https://$DOMAIN - secrets not shown."
