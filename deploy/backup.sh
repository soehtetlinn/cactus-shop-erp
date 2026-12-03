#!/usr/bin/env bash
# Dump MySQL and the n8n data volume into ~/backups, keep 14 days.
set -euo pipefail
cd "$(dirname "$0")/.."
COMPOSE="docker compose -f docker-compose.prod.yml --env-file .env.production"
STAMP=$(date +%Y%m%d-%H%M)
DEST="$HOME/backups"
mkdir -p "$DEST"

$COMPOSE exec -T mysql sh -c 'exec mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "$DEST/db-$STAMP.sql.gz"
$COMPOSE exec -T n8n tar czf - -C /home/node/.n8n . > "$DEST/n8n-$STAMP.tgz"
$COMPOSE exec -T app tar czf - -C /app/storage app > "$DEST/storage-$STAMP.tgz"

find "$DEST" -name '*-*.gz' -mtime +14 -delete
find "$DEST" -name '*-*.tgz' -mtime +14 -delete
echo "Backup $STAMP done"
