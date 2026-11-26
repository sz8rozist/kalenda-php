# Kalenda – PHP (Symfony + Vue)

A Kalenda időpontfoglaló újraírása. Monorepó:

| Mappa | Mi |
| --- | --- |
| `api/` | Symfony 7.4 LTS (PHP 8.4) + API Platform + Doctrine – JSON API (`/api/v1`), e-mail sablonok (Twig), ütemezők (Messenger + Scheduler) |
| `web/` | Vue 3 + Vite + TypeScript + Vue Router + Pinia + Tailwind 4 – a webes felület (SPA) |

Előzmények és referencia: [kalenda-java-backend](../kalenda-java-backend) (API-szerződés, üzleti logika, `docs/PLAN.md`), [kalenda-angular-frontend](../kalenda-angular-frontend) (oldalak, útvonalak), `_kalenda-design` (képernyőtervek).
A Flutter-mobilapp (vállalkozó + munkatárs) ugyanerre az API-ra épül.

## Fejlesztés

```bash
docker compose up -d db mailpit     # MariaDB 10.11 (localhost:3307, kalenda/secret), Mailpit (http://localhost:8026)
docker compose up -d api            # Symfony API: http://localhost:8000
docker compose exec api php bin/console doctrine:migrations:migrate -n

cd web && npm install && npm run dev   # http://localhost:5173 – a /api hívásokat a :8000-es API-ra proxyzza
```

Composer parancsok a konténerben: `docker compose exec api composer require …`, `docker compose exec api php bin/console …`.

## Adatbázis

A **meglévő** Kalenda-séma (54 tábla; Laravel → .NET → Java örökség) a `api/migrations/schema/baseline.sql`-ben van, a
`Version20261126000001` migráció tölti be. Ha az `businesses` tábla már létezik (éles DB), a baseline csak lefutottnak jelölődik.
Innentől minden sémaváltozás új Doctrine-migráció. A jelszavak (bcrypt `$2y$`), a Sanctum-tokenek (`personal_access_tokens`)
és a Laravel-formátumú titkosított oszlopok kompatibilisek maradnak.

## Állapot

- ✔ 0. fázis – váz: Symfony + API Platform + Doctrine, Docker (MariaDB, Mailpit), baseline-séma, Vue + Tailwind váz, design tokenek, auth- és vállalkozói layout (menü)
- ☐ 1. hitelesítés és vállalkozás · 2. szolgáltatások, munkatársak, nyitvatartás · 3. naptár és foglalás, nyilvános foglalás · 4. ügyfelek, hűség, kampány, bérlet · 5. pénzügy, készlet, bér, Stripe · 6. munkatársi portál, admin, mobil-API, ütemezők
