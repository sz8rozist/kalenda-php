#!/usr/bin/env bash
# Éles telepítés / frissítés a VPS-en: `./deploy/deploy.sh`
# Első indításnál előbb készítsd el az .env.prod fájlt (ld. .env.prod.example és deploy/README.md).
set -euo pipefail
cd "$(dirname "$0")/.."

[ -f .env.prod ] || { echo "Hiányzik az .env.prod (másold az .env.prod.example fájlból és töltsd ki)."; exit 1; }
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod"

git pull --ff-only
$DC build
$DC up -d db
# Séma: friss adatbázison létrehozza, meglévőn csak az újakat futtatja
$DC run --rm --no-deps app php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
$DC up -d
docker image prune -f >/dev/null
$DC ps
echo "Kész."
