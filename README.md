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
- ✔ 1a. fázis – hitelesítés: belépés (cookie-s session + XSRF, vagy `device_name`-mel bearer token), regisztráció, kilépés, `/me` (+ profil, jelszó, fiók törlése), elfelejtett / új jelszó (levél a Mailpitbe); Vue: belépés, regisztráció, jelszó-oldalak, profil, router-őrök, vállalkozói oldalsáv
- ✔ 1b. fázis – vállalkozás: varázsló (adatok + üzemmód, szolgáltatások, munkatársak; egy tranzakcióban, próbaidővel és alapértelmezett nyitvatartással), adatlap, üzemmód, lemondási szabályok, heti nyitvatartás, értesítések, irányítópult (darabszámok; a mai foglalások, analitika, bevétel a 3. és 5. fázisban töltődik fel)
- ✔ 2a. fázis – kínálat és csapat: szolgáltatások (+ kiegészítők), munkatársak (munkaidő, végzett szolgáltatások, meghívó-levél, hozzáférés megvonása, törlés), szabadságok és szabadság-igénylések elbírálása, heti szünetek. Az egyszerű táblák SQL-je `*Repository` osztályokban (DBAL), az entitás csak ahol viselkedés is van (User, Business…).
- ✔ 3a. fázis – naptár és foglalás (vállalkozói oldal): szabad időpontok (munkaidő, nyitvatartás, szabadságok, szünetek, puffer, meglévő foglalások, bérlés-lépésköz), naptár-rács API (foglalások, szabadnapok, zárvatartások), foglalás lista / részletező / felvitele / státuszváltás; Vue: naptár (hónap, hét, lista, táblázat), foglalás felvitele időpont-választóval, részletező fizetés-kártyával. A státuszváltás `AppointmentStatusChanged` eseményt küld – a várólista, bérlet, hűség, készlet kezelői erre iratkoznak fel.
- ✔ 2b. fázis – pályák / termek és csoportos alkalmak: foglalási oldal beállításai (bemutatkozás, tudnivalók, módok be-/kikapcsolása a csomag szerint), csoportos alkalmak (kiírás heti ismétléssel, módosítás, lemondás a jelentkezők értesítésével, jelentkező felvétele), pálya / terem (`kind=resource`) bérlés-szolgáltatással, változó időtartamú szabad idősávok és bérlés-foglalás, publikus csoportos jelentkezés; a levelek (visszaigazolás, jóváhagyás, lemondás, vállalkozói értesítő) egyéni / csoportos / bérlés szövegezéssel; Vue: alkalmak, pályák, szolgáltatás-űrlap típus-választó, foglalási oldal fülei.
- ✔ 4a. fázis – ügyfelek (mini-CRM, csomag: crm): ügyféllista kereséssel és statisztikával, adatlap (foglalások lapozva, belső jegyzet, előleg-mentesség, marketing-hozzájárulás rögzítése, számlázási adatok, no-show védelem jelzése, hűségpont-napló olvasása), leiratkozó oldal (`/leiratkozas/{token}`, GET megerősít, POST leiratkoztat); Vue: ügyféllista és adatlap. Hátra van: 4b hűségprogram (beállítás, beváltás, kézi módosítás, pontjóváírás), 4c kampányok, 4d bérletek és utalványok.
- ✔ 4b. fázis – hűségprogram (csomag: loyalty): beállítások, ranglista és legutóbbi mozgások, beváltás és kézi korrekció ügyfelenként (sorzárral, az egyenleg nem mehet mínuszba), pontjóváírás foglalás teljesítésekor (`AppointmentStatusChanged` esemény; foglalásonként egyszer, bérlettel fedezett alkalomért nincs pont; a tömeges `awardPending()` az ütemező fázisában kapcsolódik be); Vue: hűségprogram oldal, ügyfél-adatlap beváltás / korrekció.
- ✔ 4c. fázis – kampányok (csomag: campaigns): piszkozat (létrehozás, szerkesztés, törlés), szegmensek (mind, rég nem járt, szolgáltatás, új vendég, hűségjutalom), élő címzett-szám, tesztlevél, kiküldés (csak a marketing-hozzájárulást adott ügyfeleknek; naponta 3 kampány; dupla kattintás ellen atomikus zárolás; `{nev}` személyre szabás; leiratkozó link + List-Unsubscribe fejlécek); a publikus foglalás a bejelölt hozzájárulást rögzíti; Vue: kampánylista és -űrlap. Hátra van: 4d bérletek és utalványok.
- ✔ 4d. fázis – bérletek és utalványok: konstrukciók (bérlet alkalmakkal / utalvány értékkel; létrehozás, szüneteltetés, törlés), pultos eladás olvasható kóddal (levél a vevőnek, ajándék-levél a megajándékozottnak), eladottak listája, nyilvános utalvány-oldal (`/utalvany/{uuid}`, nyomtatható); kód beváltása foglaláskor (egyéni, csoportos, bérlés; sorzárral, a keret levonódik, lemondáskor visszajár), előzetes kódellenőrzés (`/check-pass`); a foglalási űrlapokon bérlet-kód és marketing-hozzájárulás mező. Az online vásárlás (Stripe Checkout) és a pénztári tétel / bizonylat az 5. fázisban kapcsolódik be. **A 4. fázis kész.**
- ✔ 5a. fázis – pénztár és kiadások: napi összesítő (fizetési módonként, várt készpénz, lefizetésre váró foglalások), helyszíni fizetés, egyéb bevétel, befizetés / kivét, napi zárás és feloldás (zárt napra nem lehet rögzíteni); a pultos bérlet-eladás pénztári tételt hoz létre; kiadások (szűrés, havi ismétlődés jelölése, CSV havi összesítő); Vue: Pénztár és Kiadások oldal. Hátra van az 5. fázisból: 5b készlet / beszerzés, 5c munkaidő és bér, 5d Stripe / online előleg / kifizetések, 5e számlázás, árajánlatok, riportok, tevékenységnapló; a bizonylatkép feltöltése a képtár-fázisban.
- ✔ 5b. fázis – készlet és beszerzés: termékek (kiszerelés, alacsony készlet jelzés, inaktiválás eladott terméknél), termékeladás (készletcsökkenés, pénztári tétel, vevő felvétele), szolgáltatás-recept és fedezet (`PUT /services/{id}/materials`), anyagfogyás foglalás teljesítésekor (megkezdett kiszerelés törtrésze követve; a tömeges `consumePending()` az ütemező fázisában kapcsolódik be), beszállítók, beszerzési rendelések (piszkozat → megrendelve → bevételezve / sztornó, rendelési javaslat, bevételezéskor készletnövelés és anyagköltség-kiadás); Vue: Termékek és Beszerzés oldal, recept-szerkesztő a szolgáltatás-űrlapon.
- ✔ 5c. fázis – munkaidő és bér (csomag: timesheet): be- / kicsekkolás (a beosztott szünetekkel), kézi műszakok (átfedés, 24 órás határ, lezárt hónap védelme), havi összesítő (tervezett / csekkolt / foglalások szerinti óra, túlóra, becsült bér órabér vagy havi fix szerint, szolgáltatás- és termékjutalék), havi zárás pillanatképpel és feloldás, a bér kiadásként könyvelése (duplázás nélkül), CSV export, munkatársi bér-beállítás; Vue: Munkaidő és bér oldal. Az elfelejtett műszak értesítője az ütemező fázisában jön.
- ✔ 5d. fázis (1. rész) – Stripe online fizetés (nyers HTTP kliens, SDK nélkül, mint a Java-oldalon): fizetési beállítások (előleg: nincs / százalékos / teljes, visszatérítési határidő, online fizetés kapcsoló), Stripe Connect (Express, Managed Risk: onboarding-link, állapot-szinkron, irányítópult-link), előleg Stripe Checkouttal direct charge-dzsel és platform-jutalékkal (egyéni, csoportos és bérlés foglalásnál; a no-show múlt miatti kötelező előleg is), idempotens megerősítés (webhook + visszatérés a Checkoutból, a session_id szerver-oldali ellenőrzésével), aláírt webhook (`/webhooks/stripe`: checkout.session.completed, account.updated), visszatérítés lemondáskor (ügyfél: határidőn kívül; vállalkozó: kapcsolóval; sikertelen visszatérítésnél értesítő), bérlet / utalvány online vásárlása Stripe Checkouttal; Vue: Online fizetés oldal, Checkoutból visszatérés a kezelő oldalon, bérlet-vásárlás a foglalási oldalon. **Fontos: a Stripe-hívásokat a valódi Stripe ellen még nem próbáltam (nincs kulcs a fejlesztői környezetben); a saját oldalt egy helyi, hamis Stripe-szerverrel ellenőriztem (kérés-formátum, fejlécek, összegek, jutalék, webhook-aláírás, idempotencia, visszatérítés).** Hátra van az 5d-ből: kifizetések (payouts) nézet, platform-előfizetés (Stripe Billing) és platform-számlák, mobil PaymentSheet (PaymentIntent).
- ✔ 3b. fázis – nyilvános foglalás: foglalási oldal adatai (`/api/v1/public/businesses/{slug}`), szabad időpontok, foglalás (kiegészítőkkel; pending állapotban), kezelő link (megtekintés, áthelyezés, lemondás) és lemondó link; foglalás-levelek (visszaigazolás .ics-szel, jóváhagyás, lemondás, áthelyezés, vállalkozói értesítő + harang), `GET /booking/invite/{token}/idopont.ics`; Vue: foglalás (3 lépés), visszaigazolás, kezelés, lemondás.
- ✔ 3c. fázis – várólista és értékelés: nyilvános feliratkozás / leiratkozás, tulajdonosi lista (státusz-számlálók, kézi értesítés, eltávolítás), automatikus ajánlat lemondáskor (a legrégebben várakozó kapja, 2 óra elsőbbség; az `AppointmentStatusChanged` eseményre iratkozik fel), `WaitlistOffers::expireStaleOffers()` az ütemezőnek; értékelés a levélbeli linkről (`/velemeny/{token}?r=n`), negatív értékelés riasztása, tulajdonosi értékelés-lista + beállítások (Google link), `ReviewRequests` az ütemezőnek.
- ☐ ütemezők (15 percenként lejárt ajánlatok, értékelés-kérés, foglalás-emlékeztető levél) a 6. fázisban · 4. a bérlet-kód és az online előleg (Stripe) a foglalásnál; a szolgáltatás képe (MinIO), a recept (készlet-fázis), a munkatárs lemondó e-mailje törléskor · 4. ügyfelek, hűség, kampány, bérlet · 5. pénzügy, készlet, bér, Stripe · 6. munkatársi portál, admin, mobil-API, ütemezők, landing

## Hitelesítés (API-szerződés – a Java backenddel azonos)

| | |
| --- | --- |
| Web | `GET /sanctum/csrf-cookie` → `XSRF-TOKEN` cookie; módosító kéréseknél `X-XSRF-TOKEN` fejléc (hiba: 419). A kérés `Origin`/`Referer` hostja szerepeljen a `SANCTUM_STATEFUL_DOMAINS`-ben (alapból localhost-változatok + `FRONTEND_URL`). |
| Mobil | `POST /api/v1/auth/login` `device_name`-mel → `{user, token}`; ezután `Authorization: Bearer {id}\|{token}` (Sanctum-kompatibilis `personal_access_tokens`) |
| Végpontok | `POST auth/login · auth/register · auth/logout · auth/forgot-password · auth/reset-password`, `GET/PATCH/DELETE me`, `PUT me/password`, `DELETE me/registration` |
| Hibák | `401 {message}`, `419`, `422 {message, errors:{mező:[üzenet]}}`, `429` |
| Session | `sessions` tábla (PdoSessionHandler); süti 400 nap, érvényesség: `SESSION_LIFETIME` perc inaktivitás ("emlékezz rám"-mal nincs lejárat) |
