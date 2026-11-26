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
```bash
./deploy/deploy.sh
```
Ez letölti a kódot, megépíti az image-et, elindítja az adatbázist, lefuttatja a migrációkat (friss adatbázison létrehozza a sémát), majd mindent elindít.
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

## 6. Frissítés
```bash
./deploy/deploy.sh
```
(`git pull` + újraépítés + migráció + újraindítás.)

## 7. Mentés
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
- A képek a compose-ban futó MinIO-ban tárolódnak (`minio` szolgáltatás, `miniodata` kötet; a konzolja nincs kitéve – `ssh -L 9001:…` alagúton át érhető el). Az `MEDIA_S3_ACCESS_KEY` / `MEDIA_S3_SECRET_KEY` a MinIO root-belépő is. Külső MinIO-hoz írd át az `MEDIA_S3_ENDPOINT`-ot és töröld a `minio` szolgáltatást a compose-ból. A `backup.sh` a képeket is menti, ha `MEDIA_STORAGE=local`; MinIO-nál a `miniodata` kötetet kell menteni (pl. `mc mirror`).
- Az éles adatbázis, ha már van régi (Laravel / Java) sémája, a baseline migrációt kihagyja, és csak az újakat futtatja.
