<script setup lang="ts">
import LegalLayout from '@/components/LegalLayout.vue'
</script>

<template>
  <LegalLayout heading="Általános Szerződési Feltételek" effective="2026. október 27.">
      <p>Jelen Általános Szerződési Feltételek (ÁSZF) a Kalenda időpontfoglaló és vállalkozásirányítási szolgáltatás (a továbbiakban: <b>Szolgáltatás</b>) igénybevételének feltételeit szabályozzák a Szolgáltató és a Szolgáltatást használó vállalkozás (a továbbiakban: <b>Felhasználó</b>) között.</p>

      <h2>1. A Szolgáltató adatai</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Név</th><td>Rózsa István Ferenc egyéni vállalkozó</td></tr>
        <tr><th>Székhely</th><td>6724 Szeged, Csongrádi sugárút 122/A 7/18</td></tr>
        <tr><th>Nyilvántartási szám</th><td>55463861</td></tr>
        <tr><th>Adószám</th><td>56772007-1-26</td></tr>
        <tr><th>E-mail</th><td>ristvan98&#64;gmail.com</td></tr>
        <tr><th>Telefon</th><td>+36 30 156 2667</td></tr>
        <tr><th>Weboldal</th><td>www.kalenda.hu</td></tr>
      </v-table>
      <p>A Szolgáltató alanyi adómentes, ezért a Szolgáltatás díja áfát nem tartalmaz.</p>

      <h2>2. A Szolgáltatás leírása</h2>
      <p>A Kalenda egy online felület, amelyen a Felhasználó saját foglalási oldalt, naptárat, szolgáltatás- és alkalmazott-kezelést, ügyfélnyilvántartást, értesítéseket és további, a csomagtól függő funkciókat használhat. A Felhasználó ügyfelei a Felhasználó foglalási oldalán időpontot foglalhatnak, és a Felhasználó által bekapcsolt esetben online is fizethetnek.</p>
      <p>A Szolgáltató a Felhasználó és az ügyfelei közötti szerződés (a lefoglalt szolgáltatás nyújtása) félként nem vesz részt: a szolgáltatás nyújtásáért, annak minőségéért és árazásáért a Felhasználó felel.</p>

      <h2>3. Regisztráció és fiók</h2>
      <ul>
        <li>A Szolgáltatás használatához regisztráció szükséges. A regisztrációval a Felhasználó kijelenti, hogy az adatai valósak, és jelen ÁSZF-et, valamint az <RouterLink to="/adatkezeles">Adatkezelési tájékoztatót</RouterLink> megismerte és elfogadja.</li>
        <li>A Felhasználó felelős a fiókjához tartozó belépési adatok titokban tartásáért és a fiókján keresztül végzett tevékenységekért.</li>
        <li>A Szolgáltatást kizárólag üzleti célra, cselekvőképes személy vagy gazdálkodó szervezet használhatja.</li>
      </ul>

      <h2>4. Próbaidő</h2>
      <ul>
        <li>Minden új Felhasználó <b>14 napos, díjmentes próbaidőt</b> kap, bankkártya megadása nélkül, a teljes (Professional) funkciókészlettel.</li>
        <li>A próbaidő végén a Szolgáltatás további használatához a Basic vagy a Professional csomag megvásárlása szükséges. A próbaidő lejártával a fiók zárolásra kerül: a vezérlőpult és a foglalási oldal nem érhető el, a Felhasználó adatai azonban megmaradnak, és előfizetés megkötése után újra elérhetővé válnak.</li>
        <li>A próbaidő végén a Szolgáltató nem von le pénzt, és automatikusan nem hoz létre előfizetést.</li>
      </ul>

      <h2>5. Csomagok és díjak</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Basic</th><td>4 990 Ft / hó (áfamentes)</td></tr>
        <tr><th>Professional</th><td>9 990 Ft / hó (áfamentes)</td></tr>
      </v-table>
      <p>A csomagok tartalma és korlátai a <RouterLink to="/">kezdőlapon</RouterLink> és a felület csomagválasztó oldalán olvashatók. A Szolgáltató a díjakat és a csomagok tartalmát megváltoztathatja; a változásról az érvényes előfizetéssel rendelkező Felhasználót a hatálybalépés előtt legalább 15 nappal e-mailben értesíti. A módosítást nem elfogadó Felhasználó az előfizetést a változás hatálybalépése előtt lemondhatja.</p>

      <h2>6. Előfizetés, fizetés, lemondás</h2>
      <ul>
        <li>Az előfizetés díját a Stripe Payments Europe Ltd. (Stripe) fizetési szolgáltatáson keresztül, bankkártyával kell megfizetni. A díj havonta, előre, automatikusan terhelődik az előfizetés megkötésének napján kezdődő számlázási időszakokra.</li>
        <li>A Felhasználó az előfizetést bármikor lemondhatja a felületen (Csomagok → Számlázás). A lemondás a már megfizetett időszak végén lép hatályba; a Felhasználó addig használhatja a Szolgáltatást. Az időarányos díj visszatérítésére nincs lehetőség, kivéve, ha jogszabály ettől eltérően rendelkezik.</li>
        <li>Sikertelen fizetés esetén a Stripe a szabályai szerint újrapróbálkozhat. Ha a díj végül nem fizetődik meg, a Szolgáltató az előfizetést felfüggesztheti vagy megszüntetheti, amelynek következtében a fiók a 4. pontban leírtak szerint zárolásra kerülhet.</li>
        <li>A Szolgáltató a díjról a hatályos jogszabályok szerint számlát vagy azzal egyenértékű bizonylatot állít ki, amelyet elektronikusan, e-mailben juttat el a Felhasználónak.</li>
      </ul>

      <h2>7. Online fizetés a Felhasználó ügyfelei felé</h2>
      <ul>
        <li>A Felhasználó bekapcsolhatja, hogy az ügyfelei a foglaláskor előleget vagy a teljes árat online (bankkártyával) kifizessék, illetve bérletet vagy ajándékutalványt vásároljanak. Ehhez a Felhasználónak a Stripe Connect szolgáltatásban saját fizetési fiókot kell létrehoznia és a Stripe feltételeit elfogadnia.</li>
        <li>Az ügyfél fizetése közvetlenül a Felhasználó Stripe-fiókjára érkezik, és onnan a Stripe a Felhasználó bankszámlájára utalja ki. A Szolgáltató az ügyfelek pénzét nem kezeli.</li>
        <li>A Szolgáltató a bonyolított online fizetések után platformjutalékot számíthat fel, amelynek mértéke jelenleg a fizetett összeg <b>3%-a</b>. A Stripe feldolgozási díját – a Stripe feltételei szerint – a Felhasználó viseli. A jutalék és a díjak a Stripe-on keresztül, a kifizetésből kerülnek levonásra.</li>
        <li>Az online fizetések minimális összege <b>1 000 Ft</b>; ennél kisebb előleg esetén a rendszer az összeget a minimumra emeli, illetve ha a foglalás teljes ára is kisebb, online fizetést nem kér.</li>
        <li>A Felhasználó felelős a lemondási és visszatérítési szabályai meghatározásáért és betartásáért, az ügyfeleinek kiállított számlákért és a vonatkozó fogyasztóvédelmi szabályok (pl. tájékoztatás, elállási jog, annak kivételei) teljesítéséért.</li>
      </ul>

      <h2>8. A Felhasználó kötelezettségei</h2>
      <ul>
        <li>A Felhasználó a Szolgáltatást csak jogszerű célra használhatja; tilos a Szolgáltatás működését zavarni, a rendszer biztonságát megkerülni, jogsértő vagy félrevezető tartalmat közzétenni.</li>
        <li>A Felhasználó az ügyfelei személyes adatainak kezelésében <b>adatkezelőnek</b> minősül; felel azért, hogy az adatok kezelésére jogalapja legyen, és az ügyfeleit megfelelően tájékoztassa. A Szolgáltató ezen adatok tekintetében <b>adatfeldolgozóként</b> jár el az <RouterLink to="/adatkezeles">Adatkezelési tájékoztatóban</RouterLink> foglaltak szerint.</li>
        <li>A Felhasználó által megadott tartalmakért (pl. szolgáltatások leírása, képek, ügyféladatok) a Felhasználó felel, és szavatol azért, hogy azok közzétételére jogosult.</li>
      </ul>

      <h2>9. Rendelkezésre állás, karbantartás</h2>
      <p>A Szolgáltató törekszik a Szolgáltatás folyamatos elérhetőségére, de nem vállal kötelezően teljesítendő rendelkezésre állási szintet. A tervezett karbantartásról a Szolgáltató lehetőség szerint előre tájékoztat. A Szolgáltató jogosult a Szolgáltatást fejleszteni, módosítani, funkciókat megszüntetni, ha ez a Felhasználó jogait lényegesen nem sérti.</p>
      <p>A Felhasználó felel azért, hogy a Szolgáltatásban tárolt fontos adatairól szükség szerint saját másolatot készítsen.</p>

      <h2>10. Felelősség</h2>
      <ul>
        <li>A Szolgáltató a Szolgáltatást „ahogy van” alapon nyújtja, és a jogszabályok által megengedett mértékig kizárja a felelősségét a közvetett károkért, az elmaradt haszonért, valamint az olyan károkért, amelyek a Stripe, a levelezés- vagy hálózati szolgáltatók, illetve más harmadik fél szolgáltatásának kiesésére vezethetők vissza.</li>
        <li>A Szolgáltató összes felelőssége szerződésszegés esetén legfeljebb a Felhasználó által a kár bekövetkezését megelőző 12 hónapban megfizetett díj összegéig terjed, kivéve, ha jogszabály ettől eltérően rendelkezik (pl. szándékos vagy súlyos gondatlan károkozás, életben, testi épségben vagy egészségben okozott kár).</li>
        <li>A Szolgáltató nem felel a Felhasználó és az ügyfelei közötti jogviszonyból eredő igényekért, vitákért.</li>
      </ul>

      <h2>11. Szellemi tulajdon</h2>
      <p>A Szolgáltatás, a felület, a logó és a kapcsolódó szoftver szerzői jogi védelem alatt áll, azok minden joga a Szolgáltatót illeti. A Felhasználó a díj megfizetése mellett a Szolgáltatás használatára nem kizárólagos, nem átruházható használati jogot kap. A Felhasználó által feltöltött tartalmak a Felhasználó tulajdonában maradnak; ezek tárolására és megjelenítésére a Felhasználó a Szolgáltatónak a Szolgáltatás nyújtásához szükséges mértékű jogot ad.</p>

      <h2>12. A szerződés megszűnése</h2>
      <ul>
        <li>A Felhasználó a szerződést bármikor megszüntetheti a fiók törlésének kérésével (ristvan98&#64;gmail.com) vagy az előfizetés lemondásával (ez utóbbi a fiókot nem törli).</li>
        <li>A Szolgáltató a szerződést azonnali hatállyal felmondhatja, ha a Felhasználó az ÁSZF-et súlyosan megszegi, jogsértő módon használja a Szolgáltatást, vagy a díj fizetésével tartósan késedelembe esik.</li>
        <li>Az adatok törlésére és megőrzésére az <RouterLink to="/adatkezeles">Adatkezelési tájékoztató</RouterLink> az irányadó. Az inaktív, próbaidő-lejárt, előfizetés nélküli fiókokat a Szolgáltató – előzetes e-mailes értesítés után – törölheti.</li>
      </ul>

      <h2>13. Az ÁSZF módosítása</h2>
      <p>A Szolgáltató jogosult az ÁSZF-et egyoldalúan módosítani. A módosításról a Felhasználót a hatálybalépés előtt legalább 15 nappal e-mailben értesíti. Ha a Felhasználó nem fogadja el a módosítást, a szerződést a hatálybalépés előtt jogosult megszüntetni; ennek hiányában a Szolgáltatás további használata a módosított ÁSZF elfogadásának minősül.</p>

      <h2>14. Vegyes rendelkezések</h2>
      <ul>
        <li>A szerződésre a magyar jog az irányadó. A felek a vitás kérdéseket elsősorban egyeztetéssel rendezik; ennek eredménytelensége esetén a hatáskörrel és illetékességgel rendelkező magyar bíróság jár el.</li>
        <li>A Szolgáltató kapcsolattartási adatai az <RouterLink to="/impresszum">Impresszumban</RouterLink> találhatók.</li>
        <li>Ha jelen ÁSZF valamely rendelkezése érvénytelen, az a többi rendelkezés érvényességét nem érinti.</li>
      </ul>
  </LegalLayout>
</template>
