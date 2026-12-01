#!/usr/bin/env bash
# Éles telepítés / frissítés a VPS-en: `./deploy/deploy.sh`
#   (alap)     csak a friss app-image-et húzza le (a GitHub Actions építi), migrál, újraindít
#   --config   előtte `git pull`: a repó fájljait (compose, szkriptek) is frissíti
#   --all      az összes külső image-et is frissíti (MariaDB, GlitchTip, MinIO…)
# Első indításnál előbb készítsd el az .env.prod fájlt (ld. .env.prod.example és deploy/README.md).
set -euo pipefail
cd "$(dirname "$0")/.."

[ -f .env.prod ] || { echo "Hiányzik az .env.prod (másold az .env.prod.example fájlból és töltsd ki)."; exit 1; }
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod"

UPDATE_CONFIG=0; PULL_ALL=0
for arg in "$@"; do
  case "$arg" in
    --config) UPDATE_CONFIG=1 ;;
    --all) PULL_ALL=1 ;;
    *) echo "Ismeretlen kapcsoló: $arg"; exit 1 ;;
  esac
done

[ "$UPDATE_CONFIG" = 1 ] && git pull --ff-only

if [ "$PULL_ALL" = 1 ]; then
  $DC pull
else
  # Csak az app-image (a scheduler ugyanezt használja); a hiányzó külső image-eket az `up` úgyis lehúzza
  $DC pull app
fi

$DC up -d db
# Séma: friss adatbázison létrehozza, meglévőn csak az újakat futtatja
$DC run --rm --no-deps app php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
$DC up -d
docker image prune -f >/dev/null
$DC ps
echo "Kész."
