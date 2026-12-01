# Éles telepítés VPS-re

Egy szerver, egy domain, Docker. A `app` konténer (FrankenPHP = Caddy + PHP) szolgálja ki a felületet és az API-t, automatikus HTTPS-sel;
mellette fut az `scheduler` (ütemezett feladatok) és a `db` (MariaDB).

## 1. A szerver előkészítése (egyszer)
- Ubuntu / Debian VPS, legalább 2 GB RAM.
- A domain **A-rekordja** a VPS IP-címére mutasson (a HTTPS-tanúsítványhoz kell).
- Tűzfal: csak a 22 (SSH), 80, 443 (TCP + UDP) legyen nyitva (`ufw allow 22,80,443/tcp && ufw allow 443/udp && ufw enable`).
- Docker + Compose: `curl -fsSL https://get.docker.com | sh`

## 2. Kód és beállítás
```bash
cd /opt && git clone https://github.com/sz8rozist/kalenda-php.git && cd kalenda-php
cp .env.prod.example .env.prod
nano .env.prod          # töltsd ki: APP_SECRET (openssl rand -hex 32), domain, adatbázis-jelszavak, SMTP, Stripe…
chmod 600 .env.prod
```
Az `.env.prod` titkokat tartalmaz, **nincs commitolva** (a `.gitignore` kizárja).

## 3. Indítás
Az éles image-et a **GitHub Actions** építi (`.github/workflows/docker.yml`) és a `ghcr.io/sz8rozist/kalenda-php:latest` néven tölti fel; a szerveren **nem épül semmi**, csak a kész image töltődik le.

Előkészület (egyszer):
- A GitHubon a repó **Actions** fülén várd meg, hogy a „Docker image” workflow lefusson (zöld pipa), így létezik az image.
- Ha a csomag privát (privát repó esetén alapból az): a szerveren be kell jelentkezned a registrybe egy `read:packages` jogú GitHub tokennel (Settings → Developer settings → Personal access tokens):
```bash
echo GITHUB_TOKEN | docker login ghcr.io -u GITHUB_FELHASZNALO --password-stdin
```
  (A csomagot a GitHubon, a Package settings alatt nyilvánossá is teheted, akkor nem kell bejelentkezés.)

```bash
./deploy/deploy.sh
```
Ez letölti a friss image-et, elindítja az adatbázist, lefuttatja a migrációkat (friss adatbázison létrehozza a sémát), majd mindent elindít.
Az első indításnál a Caddy pár másodperc alatt kéri le a HTTPS-tanúsítványt.

Nyisd meg: `https://a-domained`.

## 4. Admin felhasználó
Regisztrálj a felületen, majd add meg az admin jogot:
```bash
docker compose -f docker-compose.prod.yml --env-file .env.prod exec app php bin/console app:admin:promote te@email.hu
```

## 5. Stripe webhook
A Stripe irányítópultján (Developers → Webhooks) add meg a végpontot: `https://a-domained/webhooks/stripe`, és a kapott titkot
tedd az `.env.prod`-ba `STRIPE_WEBHOOK_SECRET` néven (majd `./deploy/deploy.sh` vagy `docker compose … up -d`).
Kapcsold be ezeket az eseményeket: `checkout.session.completed`, `payment_intent.succeeded`, `account.updated`, `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.payment_succeeded`, `invoice.payment_failed`. (A `account.updated` a Connect-fiókokhoz tartozik: ahhoz a webhookot „Connected accounts” eseményekre is hozd létre.)

## 6. Hibakövetés (GlitchTip)
A `glitchtip` szolgáltatás (a mellette futó PostgreSQL-lel és Valkey-vel) a `GLITCHTIP_HOST` aldomainen érhető el (A-rekord ugyanarra a VPS-re, a Caddy kér hozzá tanúsítványt). Az `.env.prod`-ban töltsd ki: `GLITCHTIP_HOST`, `GLITCHTIP_SECRET_KEY` (`openssl rand -hex 32`), `GLITCHTIP_DB_PASSWORD`, `BREVO_API_KEY` (a GlitchTip levelei: meghívók, jelszó-visszaállítás).
1. Az első indítás után nyisd meg `https://GLITCHTIP_HOST`, és **regisztrálj** – az első felhasználó lesz az admin, utána a regisztráció le van tiltva (tagokat meghívóval veszel fel).
2. Hozz létre egy szervezetet és **két projektet**: egy „PHP / Symfony” (API) és egy „Vue” (böngésző) típusút. Mindegyiknek van DSN-je (`https://kulcs@GLITCHTIP_HOST/ID`).
3. Az API DSN-jét told az `.env.prod` `SENTRY_DSN` sorába, majd `./deploy/deploy.sh`. A böngészőét a GitHubon vedd fel `VITE_SENTRY_DSN` változóként (Settings → Secrets and variables → Actions → Variables), és futtasd újra a „Docker image” workflow-t – az image építésekor kerül a felületbe.
4. Kipróbálás: `docker compose -f docker-compose.prod.yml --env-file .env.prod exec app php bin/console sentry:test` – a teszt-üzenet pár másodperc múlva megjelenik a GlitchTipben.
5. A GlitchTipben állítsd be az értesítést (Project → Alerts), hogy új hibánál e-mailt kapj.
A kliens hibái (4xx: érvénytelen kérés, 404, jogosultság, túl sok kérés) nem kerülnek jelentésre, csak a 5xx és a kezeletlen kivételek. Személyes adatot nem küldünk. Az események alapból 30 napig maradnak meg.
Az Uptime Kuma (leállás-figyelés) külön, egyszerű kiegészítés lehet; a GlitchTip a kódhibákat látja.

## 7. Frissítés
Push a `main`-re → a GitHub Actions megépíti az új image-et → a szerveren:
```bash
./deploy/deploy.sh
```
Ez csak a megváltozott image-rétegeket húzza le, lefuttatja a migrációkat és újraindítja az appot. A repó fájljait (compose, szkriptek) **nem** frissíti; ha azok is változtak, használd: `./deploy/deploy.sh --config` (előtte `git pull`). Az összes külső image (MariaDB, GlitchTip…) frissítése: `./deploy/deploy.sh --all`.
A böngészős hibajelentő DSN-je (`VITE_SENTRY_DSN`) az image építésekor kerül be: a GitHubon, a repó Settings → Secrets and variables → Actions → **Variables** alatt vedd fel `VITE_SENTRY_DSN` néven, majd indítsd újra a „Docker image” workflow-t.

## 8. Mentés
```bash
./deploy/backup.sh      # backups/db-ÉÉÉÉ-HH-NN.sql.gz és storage-….tar.gz, 14 napig megtartja
```
Napi automatikus mentés: `crontab -e` → `0 3 * * * /opt/kalenda-php/deploy/backup.sh`.
A mentéseket érdemes a szerveren kívülre is másolni.

## Hasznos parancsok
```bash
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod"
$DC ps                       # állapot
$DC logs -f app              # napló
$DC logs -f scheduler        # ütemező napló
$DC exec app php bin/console app:schedule:run all   # ütemezők kézi futtatása
```

## Megjegyzések
- A felület beágyazásához (iframe) a szerver nem küld `X-Frame-Options` fejlécet.
- Az e-mailek a Brevón át mennek (API-kulccsal, `MAILER_DSN=brevo+api://KULCS@default`); a küldő domain SPF / DKIM beállítását a Brevóban kell elvégezni.
- A képek a compose-ban futó S3-kompatibilis tárolóban (RustFS) vannak (a szolgáltatás neve `minio`, adatkötete `s3data`; a konzolja nincs kitéve – `ssh -L 9001:…` alagúton át érhető el). Az `MEDIA_S3_ACCESS_KEY` / `MEDIA_S3_SECRET_KEY` a tároló belépője is. Külső S3 / MinIO-hoz írd át az `MEDIA_S3_ENDPOINT`-ot és töröld a `minio` szolgáltatást a compose-ból. A `backup.sh` a képeket csak `MEDIA_STORAGE=local` esetén menti; az `s3data` kötetet külön kell menteni.
- Az éles adatbázis, ha már van régi (Laravel / Java) sémája, a baseline migrációt kihagyja, és csak az újakat futtatja.
