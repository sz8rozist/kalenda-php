<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { api } from '@/lib/api'
import { computed, onMounted, ref } from 'vue'

interface Item { key: string | null; icon: string; title: string; desc: string }
interface Pillar { name: string; lead: string; items: Item[] }
interface PlanInfo { name: string; price: number; currency: string; limits: Record<string, number | boolean> }

const PLAN_ORDER = ['basic', 'professional'] as const
const PLAN_LABEL: Record<string, string> = { all: 'Minden csomag', basic: 'Basic', professional: 'Pro' }

/** SVG-útvonalak (24×24, vonalas) a funkciókártyák ikonjaihoz. */
const I = {
  cal: 'M4 5h16v16H4zM4 10h16M8 3v4M16 3v4',
  mail: 'M3 6h18v12H3zM3 7l9 6 9-6',
  plus: 'M12 5v14M5 12h14',
  wait: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 3',
  shield: 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z',
  book: 'M6 3h12v18H6zM10 8h4M10 12h4',
  widget: 'M4 4h16v16H4zM4 9h16M9 9v11',
  ticket: 'M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4zM14 7v10',
  heart: 'M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z',
  mega: 'M3 10v4h4l8 4V6l-8 4zM19 9a4 4 0 0 1 0 6',
  star: 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z',
  till: 'M4 8h16v12H4zM8 8V4h8v4M8 13h8M8 16h5',
  down: 'M3 7l6 6 4-4 8 8M21 11v6h-6',
  receipt: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
  inbox: 'M3 13h5l1 3h6l1-3h5M6 5h12l3 8v6H3v-6z',
  up: 'M3 17l6-6 4 4 8-8M15 7h6v6',
  folder: 'M3 6h6l2 2h10v11H3z',
  box: 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
  truck: 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19h.01M17 19h.01',
  clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
  log: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5',
}

const trust = ['14 napos ingyenes próbaidő', 'Bankkártya nem szükséges', 'Billingo integráció', 'Szólóban vagy csapattal is']
const replaces = ['Külön foglalóprogram', 'Kasszafüzet', 'Excel-táblák a kiadásokhoz', 'Külön számlázás, kézi utánkövetés', 'Papír jelenléti ív', 'Fejben tartott készlet']

const pillars: Pillar[] = [
  {
    name: 'Foglalás és ügyfelek', lead: 'Az ügyfél 0–24-ben foglal, te pedig nem telefonálsz.',
    items: [
      { key: null, icon: I.cal, title: 'Online foglalás', desc: 'Csak valóban szabad időpontra lehet foglalni – nyitvatartás, munkaidő, szünetek és szabadságok alapján.' },
      { key: null, icon: I.mail, title: 'Automatikus e-mailek', desc: 'Visszaigazolás, emlékeztető, áthelyezés, lemondás – naptár-csatolmánnyal.' },
      { key: 'addons', icon: I.plus, title: 'Kiegészítő szolgáltatások', desc: '„+ hajpakolás” foglaláskor – magasabb kosárérték, az időtartam és az ár automatikusan igazodik.' },
      { key: 'waitlist', icon: I.wait, title: 'Várólista', desc: 'Ha valaki lemond, a felszabadult időpontot a rendszer magától felajánlja a következőnek.' },
      { key: 'no_show_protection', icon: I.shield, title: 'No-show védelem', desc: 'Aki többször nem jött el, csak online előleggel foglalhat újra.' },
      { key: 'crm', icon: I.book, title: 'Ügyféltörzs', desc: 'Előzmények, költés, belső jegyzetek („allergiás a festékre”) minden vendégről.' },
      { key: 'embed_widget', icon: I.widget, title: 'Foglalás a saját weboldaladon', desc: 'Beágyazható foglalási widget – a vendég el sem hagyja az oldaladat.' },
      { key: 'group_sessions', icon: I.cal, title: 'Csoportos alkalmak és bérlés', desc: 'Órák, kurzusok jelentkezéssel, pályák és termek órás bérlése – ugyanabban a naptárban.' },
    ],
  },
  {
    name: 'Értékesítés és marketing', lead: 'Hozd vissza a vendégeket, és adj el többet.',
    items: [
      { key: 'passes', icon: I.ticket, title: 'Bérletek és ajándékutalványok', desc: 'Online vagy a pultnál eladva, nyomtatható ajándékutalvánnyal és személyes üzenettel.' },
      { key: 'loyalty', icon: I.heart, title: 'Hűségprogram', desc: 'Pont minden alkalom után, kedvezmény a beváltáskor – automatikusan.' },
      { key: 'campaigns', icon: I.mega, title: 'E-mail kampányok', desc: '„Rég nem jártál nálunk” – célzott ajánlatok, csak hozzájárult vendégeknek, leiratkozással.' },
      { key: 'reviews', icon: I.star, title: 'Vélemény-gyűjtés', desc: 'Az elégedett vendéget a Google-értékelésre tereljük, a panaszt hozzád.' },
    ],
  },
  {
    name: 'Pénzügy', lead: 'Mindig tudd, mennyi pénz jött be, mennyi van kint, és mennyi marad.',
    items: [
      { key: 'register', icon: I.till, title: 'Pénztár és napi zárás', desc: 'Befizetések fizetési módonként, egy kattintásos foglalás-lefizetés, készpénz-egyeztetés.' },
      { key: 'expenses', icon: I.down, title: 'Kiadások és nettó eredmény', desc: 'Ismétlődő kiadások, bizonylat-feltöltés – az irányítópult a valódi eredményt mutatja.' },
      { key: 'own_invoicing', icon: I.receipt, title: 'Számla és nyugta', desc: 'Online fizetés után automatikus bizonylat, kézi kiállítás is – Billingón keresztül, a NAV-adatszolgáltatást a számlázó intézi.' },
      { key: 'standalone_invoicing', icon: I.inbox, title: 'Kintlévőségek', desc: 'Lejárt számlák követése a vevőknél.' },
      { key: 'cashflow', icon: I.up, title: 'Cash-flow előrejelzés', desc: 'Várható bevétel és kiadás a következő hónapokra – lásd előre, ha szűkös lesz.' },
      { key: 'accounting_report', icon: I.folder, title: 'Riport a könyvelőnek', desc: 'Havi összesítő egy kattintással – letölthető CSV-csomag.' },
    ],
  },
  {
    name: 'Működés', lead: 'Készlet, beszerzés és csapat – papír nélkül.',
    items: [
      { key: 'inventory', icon: I.box, title: 'Készlet és anyagfelhasználás', desc: 'Termékeladás, alacsony készlet riasztás; a festék és a kellékek a szolgáltatással együtt fogynak.' },
      { key: 'purchasing', icon: I.truck, title: 'Beszerzés', desc: 'Beszállítók, rendelés az alacsony készletből, bevételezéskor készlet és kiadás automatikusan.' },
      { key: 'timesheet', icon: I.clock, title: 'Munkaidő és bér', desc: 'Be- és kicsekkolás, szabadság-igénylés, havi bér-becslés órabérrel, fix bérrel és jutalékkal.' },
      { key: 'activity_log', icon: I.log, title: 'Tevékenységnapló', desc: 'Ki, mikor, mit módosított – a kasszától a bérekig.' },
    ],
  },
]

const audiences = ['Fodrászat', 'Kozmetika', 'Körmös', 'Masszázs', 'Barber', 'Szempilla & smink', 'Személyi edző', 'Jóga-stúdió', 'Fizioterápia', 'Tanácsadás']

const steps = [
  { title: 'Hozd létre a profilodat', desc: 'Nyitvatartás, szolgáltatások, munkatársak – néhány perc az egész, fejlesztő nélkül.', example: '' },
  { title: 'Oszd meg a foglalási linked', desc: 'Egyedi címet kapsz – tedd ki a weboldaladra, Instagramra, Google-re.', example: 'kalenda.hu/booking/kovacs-fodraszat' },
  { title: 'Kapcsold be, amire szükséged van', desc: 'Pénztár, számlázás, készlet, bérek – akkor vedd használatba, amikor a vállalkozásod megkívánja.', example: '' },
]

const faqs = [
  { q: 'Kell a vendégeimnek regisztrálniuk?', a: 'Nem. A foglaláshoz elég a név és az e-mail cím; a visszaigazoló levélben kapott linkkel a foglalást kezelhetik és lemondhatják.' },
  { q: 'Mi történik a 14 napos próbaidő után?', a: 'A próbaidő alatt a teljes funkciókészletet használhatod, bankkártya nélkül. A lejárat előtt kiválasztod a hozzád illő csomagot, és fizetsz érte; ha nem választasz, a fiókod zárolódik (a foglalási oldal szünetel), de az adataid megmaradnak, és a csomagválasztás után minden újra elérhető.' },
  { q: 'Kiváltja a könyvelőt vagy a számlázó programot?', a: 'Nem, és nem is akarja. A számlákat a Billingo fiókodon keresztül állítjuk ki (a NAV-adatszolgáltatást ők intézik), a könyvelődnek pedig havi összesítőt adunk – de a könyvelés és a bevallás az ő dolga marad.' },
  { q: 'Mennyire pontos a bér-becslés?', a: 'Bruttó becslés a ledolgozott órák (vagy a foglalások), az órabér / fix bér és a jutalék alapján. Adót és járulékot nem számol – a tényleges bérszámfejtést a könyvelőd végzi.' },
  { q: 'Egyedül dolgozom. Nekem is jó?', a: 'Igen. Szóló módban nincs alkalmazott-kezelés, a felület csak arról szól, ami egy egyszemélyes vállalkozásnak kell.' },
  { q: 'Válthatok csomagot bármikor?', a: 'Igen, a váltás azonnal él. A már eladott bérletek és utalványok csomagváltás után is beválthatók maradnak.' },
]

const year = new Date().getFullYear()
const weekday = new Intl.DateTimeFormat('hu-HU', { weekday: 'long' }).format(new Date())
const active = ref(0)
const pillar = computed(() => pillars[active.value]!)

const plans = ref<Record<string, PlanInfo> | null>(null)
const basic = computed(() => plans.value?.basic)
const pro = computed(() => plans.value?.professional)
// Az árazás nélkül is megjelenik az oldal
onMounted(async () => {
  try {
    plans.value = await api<Record<string, PlanInfo>>('/plans')
  } catch {
    plans.value = null
  }
})

/** A legolcsóbb csomag, ami tartalmazza a funkciót (kulcs nélkül mindenkinek jár). */
function badge(key: string | null): string {
  if (!plans.value) return ''
  if (key === null) return PLAN_LABEL.all!
  const plan = PLAN_ORDER.find((p) => plans.value?.[p]?.limits[key] === true) ?? 'professional'
  return PLAN_LABEL[plan]!
}

function limit(plan: PlanInfo | undefined, key: string, one: string, suffix: string): string {
  const n = Number(plan?.limits[key] ?? 0)
  return n === -1 ? one : `${n} ${suffix}`
}

const money = (n: number) => n.toLocaleString('hu-HU')
const scrollTo = (id: string) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' })
</script>

<template>
  <div class="landing">
    <header class="wrap top">
      <RouterLink to="/" class="brand-link" aria-label="Kalenda – kezdőlap"><BrandLogo dark /></RouterLink>
      <nav class="nav" aria-label="Főmenü">
        <a href="#funkciok" @click.prevent="scrollTo('funkciok')">Funkciók</a>
        <a href="#hogyan" @click.prevent="scrollTo('hogyan')">Hogyan működik</a>
        <a href="#arak" @click.prevent="scrollTo('arak')">Árak</a>
        <a href="#gyik" @click.prevent="scrollTo('gyik')">GYIK</a>
        <RouterLink to="/foglalasaim">Foglalásaim</RouterLink>
        <RouterLink to="/login" class="login">Bejelentkezés</RouterLink>
        <RouterLink to="/register" class="cta-dark">Próbáld ki ingyen</RouterLink>
      </nav>
    </header>

    <section class="wrap hero">
      <div class="hero-text">
        <span class="pill">Időpontfoglalás + vállalkozásirányítás</span>
        <h1>Foglalás, pénztár, számlák, készlet és bérek. <span class="accent">Egy helyen.</span></h1>
        <p class="lead">
          A Kalenda szolgáltató vállalkozásoknak készült. Az ügyfeleid online foglalnak, te pedig ugyanitt kezeled a kasszát, a számlákat,
          a készletet és a csapatod munkaidejét – Excel és füzet nélkül.
        </p>
        <div class="actions">
          <RouterLink to="/register" class="btn-primary">
            Próbáld ki 14 napig ingyen
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
          </RouterLink>
          <a href="#funkciok" class="btn-light" @click.prevent="scrollTo('funkciok')">Mit tud a Kalenda?</a>
        </div>
        <ul class="trust">
          <li v-for="t in trust" :key="t">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#086288" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7" /></svg>{{ t }}
          </li>
        </ul>
      </div>

      <div class="hero-art" aria-hidden="true">
        <div class="card-day">
          <div class="card-head"><b>Ma, {{ weekday }}</b><span>6 foglalás</span></div>
          <div class="appt now"><b>9:00</b><span class="grow">Női vágás + hajpakolás</span><small>Anna</small></div>
          <div class="appt"><b>10:30</b><span class="grow">Festés</span><small>Réka</small></div>
          <div class="appt dashed"><b>12:00</b><span class="grow">Lemondva – várólistáról felajánlva</span></div>
        </div>
        <div class="card-close">
          <small>Napi zárás</small>
          <strong>128 400 Ft</strong>
          <div class="chips"><span>Kártya</span><span>Készpénz</span><span>Utalvány</span></div>
        </div>
        <div class="card-invoice">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0a3d57" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6" /></svg>
          Számla kiállítva · Billingo
        </div>
      </div>
    </section>

    <section class="replace">
      <div class="wrap replace-row">
        <div class="replace-title">
          <span class="eyebrow">Mit vált ki?</span>
          <h2>Egy rendszer a szétszórt eszközök helyett.</h2>
        </div>
        <div class="replace-cards">
          <div class="old"><span v-for="r in replaces" :key="r">{{ r }}</span></div>
          <div class="new">
            <span class="tick"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0a3d57" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7" /></svg></span>
            <strong>Kalenda</strong>
            <span>Minden egy fiókban, egy belépéssel.</span>
          </div>
        </div>
      </div>
    </section>

    <section id="funkciok" class="wrap features">
      <div class="section-head">
        <span class="eyebrow">Mit tud a Kalenda?</span>
        <h2>{{ pillar.lead }}</h2>
      </div>
      <div class="tabs" role="tablist" aria-label="Funkciócsoportok">
        <button v-for="(p, i) in pillars" :key="p.name" type="button" role="tab" class="tab" :class="{ on: i === active }" :aria-selected="i === active" @click="active = i">{{ p.name }}</button>
      </div>
      <div class="cards" role="tabpanel">
        <article v-for="item in pillar.items" :key="item.title" class="card">
          <span class="ico"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#086288" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="item.icon" /></svg></span>
          <h3>
            {{ item.title }}
            <span v-if="badge(item.key)" class="badge">{{ badge(item.key) }}</span>
          </h3>
          <p>{{ item.desc }}</p>
        </article>
      </div>
    </section>

    <section class="audience">
      <div class="wrap">
        <h2>Kinek készült?</h2>
        <div class="aud-chips"><span v-for="a in audiences" :key="a">{{ a }}</span></div>
        <p>Szólóban vagy csapattal – egyedül dolgozóknak egyszerűsített felülettel.</p>
      </div>
    </section>

    <section id="hogyan" class="wrap how">
      <h2>Három lépés, és élsz</h2>
      <div class="steps">
        <div v-for="(s, i) in steps" :key="s.title" class="step">
          <span class="no">{{ i + 1 }}</span>
          <h3>{{ s.title }}</h3>
          <p>{{ s.desc }}</p>
          <span v-if="s.example" class="example">{{ s.example }}</span>
        </div>
      </div>
    </section>

    <section id="arak" class="pricing">
      <div class="wrap">
        <div class="section-head narrow">
          <h2>Átlátható árak</h2>
          <p>Próbáld ki 14 napig ingyen, bankkártya nélkül – a teljes funkciókészlettel. Utána válaszd ki a hozzád illő csomagot.</p>
        </div>
        <div v-if="plans" class="plans">
          <div class="plan">
            <span class="plan-name">14 napos próbaidő</span>
            <span class="price">0 Ft</span>
            <span class="plan-for">14 napig ingyen, bankkártya nélkül.</span>
            <ul>
              <li>A teljes (Professional) funkciókészlet</li>
              <li>Korlátlan alkalmazott, szolgáltatás és foglalás</li>
              <li>Foglalási oldal, e-mail értesítők</li>
              <li>Nincs automatikus levonás – a próbaidő végén te választasz csomagot</li>
            </ul>
            <RouterLink to="/register" class="plan-btn light">Próbáld ki ingyen</RouterLink>
          </div>
          <div v-if="basic" class="plan dark">
            <span class="plan-name">{{ basic.name }} <span class="popular">Népszerű</span></span>
            <span class="price">{{ money(basic.price) }} Ft<small> / hó</small></span>
            <span class="plan-for">Foglalás + napi pénzkezelés</span>
            <ul>
              <li>{{ limit(basic, 'staff', 'Korlátlan alkalmazott', 'alkalmazott') }}</li>
              <li>{{ limit(basic, 'services', 'Korlátlan szolgáltatás', 'szolgáltatás') }}</li>
              <li>{{ limit(basic, 'appointments_per_month', 'Korlátlan foglalás', 'foglalás/hó') }}</li>
              <li>Foglalás-kiegészítők, várólista, ügyféltörzs</li>
              <li>Pénztár, kiadások, csoportos alkalmak és bérlés</li>
            </ul>
            <RouterLink to="/register" class="plan-btn accent">Ezt választom</RouterLink>
          </div>
          <div v-if="pro" class="plan">
            <span class="plan-name">{{ pro.name }}</span>
            <span class="price">{{ money(pro.price) }} Ft<small> / hó</small></span>
            <span class="plan-for">Foglalás + teljes vállalkozásirányítás</span>
            <ul>
              <li>{{ limit(pro, 'staff', 'Korlátlan alkalmazott', 'alkalmazott') }}</li>
              <li>{{ limit(pro, 'services', 'Korlátlan szolgáltatás', 'szolgáltatás') }}</li>
              <li>Minden, ami a Basic csomagban van</li>
              <li>Kintlévőségek, cash-flow, könyvelői riport</li>
              <li>Készlet, beszerzés, munkaidő és bér</li>
              <li>Bérletek, hűségprogram, kampányok, tevékenységnapló, prioritásos support</li>
            </ul>
            <RouterLink to="/register" class="plan-btn light">Ezt választom</RouterLink>
          </div>
        </div>
        <p v-else class="muted">Az árak most nem tölthetők be.</p>
      </div>
    </section>

    <section id="gyik" class="wrap faq">
      <h2>Gyakori kérdések</h2>
      <div class="faq-list">
        <details v-for="f in faqs" :key="f.q">
          <summary>
            {{ f.q }}
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0a3d57" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
          </summary>
          <p>{{ f.a }}</p>
        </details>
      </div>
    </section>

    <section class="final-wrap">
      <div class="wrap final">
        <div class="final-text">
          <h2>Kezdd el ma – öt perc alatt foglalható leszel.</h2>
          <p>14 napig ingyen, bankkártya nélkül. A próbaidő után választasz csomagot.</p>
        </div>
        <RouterLink to="/register" class="final-btn">Próbáld ki ingyen</RouterLink>
      </div>
    </section>

    <footer class="wrap foot">
      <span class="foot-brand"><b>kalenda</b>© {{ year }} · Minden jog fenntartva</span>
      <nav class="foot-legal" aria-label="Jogi információk">
        <RouterLink to="/foglalasaim">Foglalásaim</RouterLink>
        <RouterLink to="/aszf">ÁSZF</RouterLink>
        <RouterLink to="/adatkezeles">Adatkezelés</RouterLink>
        <RouterLink to="/suti">Sütik</RouterLink>
        <RouterLink to="/impresszum">Impresszum</RouterLink>
      </nav>
    </footer>
  </div>
</template>

<style scoped>
.landing { --k-bg: #f2f9ff; --k-surface: #eaf4fc; --k-line: #d9e8f5; --k-ink: #0a3d57; --k-ink-2: #3d6177; --k-muted: #577387; --k-accent: #086288; --k-accent-dark: #064c6b; --k-accent-light: #97d7ff; --k-tint: #e3f3ff; --k-navy: #086288; --k-font-body: var(--font-sans); --k-font-display: var(--font-display); display: block; background: var(--k-bg); font-family: var(--k-font-body); color: var(--k-ink); }
.landing *, .landing *::before, .landing *::after { box-sizing: border-box; }
a { color: var(--k-accent); }
h1, h2, h3, p { margin: 0; }
h1, h2 { font-family: var(--k-font-display); font-weight: 700; letter-spacing: -0.03em; }
h2 { font-size: 42px; line-height: 1.05; }

.wrap { max-width: 1200px; margin: 0 auto; padding-left: 24px; padding-right: 24px; }
.eyebrow { font-size: 13px; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; color: var(--k-accent); }

/* Fejléc */
.top { padding-top: 20px; padding-bottom: 20px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; }
.brand-link { text-decoration: none; display: inline-flex; }
.nav { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 22px; font-size: 15px; font-weight: 500; }
.nav a { color: var(--k-ink); text-decoration: none; }
.nav a:hover { text-decoration: underline; }
.nav .login { padding: 0 6px; }
.nav .cta-dark { display: inline-flex; align-items: center; min-height: 44px; padding: 0 18px; border-radius: 12px; background: var(--k-ink); color: #fff; font-weight: 600; }
.nav .cta-dark:hover { text-decoration: none; background: #064c6b; }

/* Hero */
.hero { padding-top: 40px; padding-bottom: 64px; display: flex; flex-wrap: wrap; align-items: center; gap: 48px; }
.hero-text { flex: 1 1 480px; display: flex; flex-direction: column; gap: 24px; }
.pill { align-self: flex-start; padding: 6px 12px; border-radius: 999px; background: var(--k-accent-light); font-size: 14px; font-weight: 600; }
.hero h1 { font-size: clamp(40px, 5.6vw, 68px); line-height: 1.02; letter-spacing: -0.035em; }
.accent { color: var(--k-accent); }
.lead { font-size: 19px; line-height: 1.55; color: var(--k-ink-2); max-width: 540px; }
.actions { display: flex; flex-wrap: wrap; gap: 12px; }
.btn-primary, .btn-light { display: inline-flex; align-items: center; gap: 8px; min-height: 54px; border-radius: 14px; text-decoration: none; font-size: 17px; }
.btn-primary { padding: 0 26px; background: var(--k-accent); color: #fff; font-weight: 700; }
.btn-primary:hover { background: var(--k-accent-dark); color: #fff; text-decoration: none; }
.btn-light { padding: 0 22px; background: #fff; color: var(--k-ink); font-weight: 600; }
.btn-light:hover { text-decoration: none; background: #f2f9ff; }
.trust { display: flex; flex-wrap: wrap; gap: 8px 20px; list-style: none; margin: 0; padding: 0; font-size: 15px; color: var(--k-ink-2); }
.trust li { display: flex; align-items: center; gap: 6px; }

.hero-art { flex: 1 1 400px; position: relative; min-height: 440px; }
.card-day { position: absolute; top: 0; left: 0; right: 60px; background: #fff; border-radius: 22px; padding: 22px; display: flex; flex-direction: column; gap: 14px; box-shadow: 0 30px 60px -34px rgb(8 61 87 / 40%); }
.card-head { display: flex; justify-content: space-between; align-items: center; }
.card-head b { font-size: 16px; }
.card-head span { font-size: 13px; color: var(--k-muted); }
.appt { display: flex; gap: 12px; align-items: center; padding: 12px; border-radius: 12px; background: var(--k-surface); }
.appt.now { background: var(--k-tint); }
.appt.dashed { background: transparent; border: 2px dashed #cfe0ee; color: var(--k-muted); }
.appt b { width: 46px; }
.appt small { font-size: 13px; color: var(--k-muted); }
.grow { flex: 1; min-width: 0; }
.card-close { position: absolute; right: 0; top: 210px; width: 250px; background: var(--k-ink); color: #fff; border-radius: 20px; padding: 20px; display: flex; flex-direction: column; gap: 6px; box-shadow: 0 30px 60px -30px rgb(8 61 87 / 60%); }
.card-close small { font-size: 13px; color: #cfe0ee; }
.card-close strong { font-family: var(--k-font-display); font-size: 30px; }
.chips { display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap; }
.chips span { padding: 4px 10px; border-radius: 999px; background: #1f5a78; font-size: 13px; }
.card-invoice { position: absolute; left: 24px; top: 330px; display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 14px; background: var(--k-accent-light); font-weight: 600; font-size: 15px; box-shadow: 0 20px 40px -24px rgb(8 61 87 / 50%); }

/* Mit vált ki? */
.replace { background: #fff; padding: 72px 0; }
.replace-row { display: flex; flex-wrap: wrap; gap: 40px; align-items: center; }
.replace-title { flex: 1 1 360px; display: flex; flex-direction: column; gap: 14px; }
.replace-cards { flex: 2 1 560px; display: flex; flex-wrap: wrap; gap: 16px; align-items: stretch; }
.old { flex: 1 1 260px; display: flex; flex-direction: column; gap: 8px; padding: 22px; border-radius: 18px; background: var(--k-surface); }
.old span { font-size: 16px; color: var(--k-muted); text-decoration: line-through; text-decoration-color: #a3a8ad; }
.new { flex: 1 1 220px; display: flex; flex-direction: column; justify-content: center; gap: 10px; padding: 22px; border-radius: 18px; background: var(--k-ink); color: #fff; }
.new .tick { width: 40px; height: 40px; border-radius: 11px; background: var(--k-accent-light); display: grid; place-items: center; }
.new strong { font-family: var(--k-font-display); font-size: 26px; }
.new span:last-child { font-size: 15px; color: #cfe0ee; }

/* Funkciók */
.features { padding-top: 80px; padding-bottom: 80px; display: flex; flex-direction: column; gap: 28px; }
.section-head { display: flex; flex-direction: column; gap: 10px; max-width: 720px; }
.tabs { display: flex; flex-wrap: wrap; gap: 8px; }
.tab { min-height: 46px; padding: 0 20px; border-radius: 999px; border: 0; background: #fff; color: var(--k-ink); font: inherit; font-weight: 600; font-size: 16px; cursor: pointer; }
.tab:hover { background: #f2f9ff; }
.tab.on { background: var(--k-ink); color: #fff; }
.tab:focus-visible { outline: 3px solid var(--k-accent-light); outline-offset: 2px; }
.cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
.card { padding: 22px; border-radius: 18px; background: #fff; display: flex; flex-direction: column; gap: 10px; }
.card .ico { width: 42px; height: 42px; border-radius: 12px; background: var(--k-tint); display: grid; place-items: center; }
.card h3 { font-size: 18px; font-weight: 700; display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.card p { font-size: 15px; line-height: 1.5; color: var(--k-ink-2); }
.badge { padding: 2px 8px; border-radius: 999px; background: var(--k-surface); color: var(--k-muted); font-size: 11px; font-weight: 700; letter-spacing: 0.02em; }

/* Kinek készült */
.audience { background: var(--k-navy); color: #fff; padding: 64px 0; }
.audience .wrap { display: flex; flex-direction: column; gap: 24px; }
.audience h2 { font-size: 36px; }
.aud-chips { display: flex; flex-wrap: wrap; gap: 10px; }
.aud-chips span { padding: 12px 18px; border-radius: 999px; border: 1px solid #4d8dba; font-size: 17px; font-weight: 500; }
.audience p { font-size: 16px; color: var(--k-accent-light); }

/* Három lépés */
.how { padding-top: 80px; padding-bottom: 80px; display: flex; flex-direction: column; gap: 32px; }
.steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.step { display: flex; flex-direction: column; gap: 12px; padding: 28px; border-radius: 20px; background: #fff; }
.step .no { font-family: var(--k-font-display); font-weight: 700; font-size: 48px; line-height: 1; color: var(--k-accent); }
.step h3 { font-size: 20px; }
.step p { font-size: 16px; line-height: 1.55; color: var(--k-ink-2); }
.example { align-self: flex-start; padding: 8px 12px; border-radius: 10px; background: var(--k-surface); font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }

/* Árak */
.pricing { background: #fff; padding: 80px 0; }
.pricing .wrap { display: flex; flex-direction: column; gap: 32px; }
.section-head.narrow { max-width: 680px; }
.section-head p { font-size: 17px; line-height: 1.55; color: var(--k-ink-2); }
.plans { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.plan { padding: 28px; border-radius: 20px; border: 2px solid var(--k-line); display: flex; flex-direction: column; gap: 14px; }
.plan.dark { background: var(--k-ink); border-color: var(--k-ink); color: #fff; }
.plan-name { display: flex; justify-content: space-between; align-items: center; font-weight: 700; font-size: 18px; }
.popular { padding: 4px 10px; border-radius: 999px; background: var(--k-accent-light); color: var(--k-ink); font-size: 12px; }
.price { font-family: var(--k-font-display); font-weight: 700; font-size: 40px; }
.price small { font-family: var(--k-font-body); font-size: 16px; font-weight: 500; color: var(--k-muted); }
.plan.dark .price small { color: #cfe0ee; }
.plan-for { font-size: 15px; color: var(--k-ink-2); }
.plan.dark .plan-for { color: #cfe0ee; }
.plan ul { margin: 0; padding: 0 0 0 1.1rem; display: flex; flex-direction: column; gap: 6px; font-size: 15px; color: var(--k-ink-2); }
.plan.dark ul { color: #d6d9dd; }
.plan-btn { margin-top: auto; display: inline-flex; justify-content: center; align-items: center; min-height: 48px; border-radius: 12px; text-decoration: none; font-weight: 700; }
.plan-btn.light { background: var(--k-surface); color: var(--k-ink); }
.plan-btn.light:hover { background: #e6ebf6; text-decoration: none; }
.plan-btn.accent { background: var(--k-accent-light); color: var(--k-ink); }
.plan-btn.accent:hover { background: #cfe0ee; text-decoration: none; }
.muted { color: var(--k-muted); }

/* GYIK */
.faq { padding-top: 80px; padding-bottom: 80px; display: flex; flex-wrap: wrap; gap: 40px; }
.faq h2 { flex: 1 1 300px; }
.faq-list { flex: 2 1 560px; display: flex; flex-direction: column; gap: 10px; }
details { background: #fff; border-radius: 16px; padding: 0 22px; }
summary { display: flex; justify-content: space-between; align-items: center; gap: 16px; min-height: 64px; font-weight: 600; font-size: 17px; cursor: pointer; list-style: none; }
summary::-webkit-details-marker { display: none; }
summary svg { flex: 0 0 20px; transition: transform 0.15s; }
details[open] summary svg { transform: rotate(45deg); }
summary:focus-visible { outline: 3px solid var(--k-accent-light); outline-offset: 2px; border-radius: 12px; }
details p { padding: 0 0 20px; font-size: 16px; line-height: 1.6; color: var(--k-ink-2); }

/* Záró felhívás és lábléc */
.final-wrap { padding: 0 24px 64px; }
.final { border-radius: 28px; background: var(--k-accent); color: #fff; padding: 56px 40px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 28px; }
.final-text { flex: 1 1 420px; display: flex; flex-direction: column; gap: 10px; }
.final h2 { font-size: 44px; line-height: 1.05; }
.final p { font-size: 17px; color: var(--k-tint); }
.final-btn { display: inline-flex; align-items: center; min-height: 56px; padding: 0 28px; border-radius: 14px; background: var(--k-accent-light); color: var(--k-ink); text-decoration: none; font-weight: 700; font-size: 18px; }
.final-btn:hover { background: #cfe0ee; text-decoration: none; color: var(--k-ink); }
.foot { padding-bottom: 40px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; font-size: 14px; color: var(--k-muted); }
.foot-brand { display: flex; align-items: center; gap: 8px; }
.foot-brand b { font-family: var(--k-font-display); font-size: 18px; color: var(--k-ink); }
.foot a { color: var(--k-ink); font-weight: 600; }
.foot-legal { display: flex; flex-wrap: wrap; gap: 4px 16px; }
.foot-legal a { font-weight: 500; color: var(--k-muted); }

/* A rácsok oszlopszáma szélesség szerint (auto-fill helyett: egyes böngészőkben túl magas sorokat ad). */
@media (max-width: 1100px) {
  .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 900px) {
  .steps, .plans { grid-template-columns: minmax(0, 1fr); }
}

@media (max-width: 700px) {
  .cards { grid-template-columns: minmax(0, 1fr); }
  h2 { font-size: 32px; }
  .hero { gap: 32px; }
  .hero-art { min-height: 400px; }
  .card-close { width: 220px; }
  .final { padding: 36px 24px; }
  .final h2 { font-size: 32px; }
  .audience h2 { font-size: 28px; }
}
</style>
