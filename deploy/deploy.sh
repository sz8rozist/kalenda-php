#!/usr/bin/env bash
# Éles telepítés / frissítés a VPS-en: `./deploy/deploy.sh`
#   (alap)     csak a friss app-image-et húzza le (a GitHub Actions építi), migrál, újraindít
#   --config   előtte `git pull`: a repó fájljait (compose, szkriptek) is frissíti
#   --all      az összes külső image-et is frissíti (MariaDB, GlitchTip, MinIO…)
# Első indításnál előbb készítsd el az .env.prod fájlt (ld. .env.prod.example és deploy/README.md).
set -euo pipefail
cd "$(dirname "$0")/.."

START=$SECONDS
STEPS=5
N=0
step() {
  N=$((N + 1))
  printf '\n\033[1;36m[%d/%d]\033[0m \033[1m%s\033[0m  \033[2m(eltelt: %ds)\033[0m\n' "$N" "$STEPS" "$1" "$((SECONDS - START))"
}
trap 'echo; echo -e "\033[1;31mHIBA a(z) ${N}. lépésnél (${STEPS}-ből) – a fenti sorok mutatják az okát.\033[0m"' ERR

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

step "Kód frissítése"
if [ "$UPDATE_CONFIG" = 1 ]; then
  git pull --ff-only
else
  echo "Kihagyva (csak az image frissül; a repó fájljaihoz használd a --config kapcsolót)."
fi

step "Image letöltése"
if [ "$PULL_ALL" = 1 ]; then
  $DC pull
else
  # Csak az app-image (a scheduler ugyanezt használja); a hiányzó külső image-eket az `up` úgyis lehúzza
  $DC pull app
fi

step "Adatbázis indítása"
$DC up -d --wait db

step "Adatbázis-séma frissítése (migráció)"
# Friss adatbázison létrehozza a sémát, meglévőn csak az újakat futtatja
$DC run --rm --no-deps app php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

step "Szolgáltatások indítása"
$DC up -d
docker image prune -f >/dev/null
echo
$DC ps

echo
printf '\033[1;32mKész.\033[0m Összesen: %ds\n' "$((SECONDS - START))"
