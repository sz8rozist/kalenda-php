#!/usr/bin/env bash
# Napi mentés: adatbázis + feltöltött képek. Cron: 0 3 * * * /opt/kalenda-php/deploy/backup.sh
set -euo pipefail
cd "$(dirname "$0")/.."
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod"
mkdir -p backups
STAMP=$(date +%F)
$DC exec -T db sh -c 'mariadb-dump --single-transaction -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' | gzip > "backups/db-$STAMP.sql.gz"
$DC exec -T app tar czf - -C /app/var storage > "backups/storage-$STAMP.tar.gz"
# 14 napnál régebbi mentések törlése
find backups -type f -mtime +14 -delete
echo "Mentés kész: backups/*-$STAMP.*"
