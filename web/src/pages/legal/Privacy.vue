<script setup lang="ts">
import LegalLayout from '@/components/LegalLayout.vue'
</script>

<template>
  <LegalLayout heading="Adatkezelési tájékoztató" effective="2026. október 27.">
      <p>Ez a tájékoztató azt mutatja be, hogyan kezeli a Kalenda szolgáltatás (www.kalenda.hu) a személyes adatokat az Európai Parlament és a Tanács (EU) 2016/679 rendelete (GDPR) és az információs önrendelkezési jogról szóló 2011. évi CXII. törvény szerint.</p>

      <h2>1. Az adatkezelő</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Név</th><td>Rózsa István Ferenc egyéni vállalkozó</td></tr>
        <tr><th>Székhely</th><td>6724 Szeged, Csongrádi sugárút 122/A 7/18</td></tr>
        <tr><th>Nyilvántartási szám / adószám</th><td>55463861 / 56772007-1-26</td></tr>
        <tr><th>E-mail</th><td>ristvan98&#64;gmail.com</td></tr>
        <tr><th>Telefon</th><td>+36 30 156 2667</td></tr>
      </v-table>

      <h2>2. Két szerepben kezelünk adatot</h2>
      <p><b>(a) Mi vagyunk az adatkezelő</b> a Kalendát használó vállalkozások (előfizetők) adatai esetében: regisztráció, belépés, előfizetés, számlázás, kapcsolattartás.</p>
      <p><b>(b) Mi vagyunk az adatfeldolgozó</b> azoknak az ügyfeleknek az adatai esetében, akik egy vállalkozás foglalási oldalán időpontot foglalnak vagy vásárolnak. Ezeknek az adatoknak a kezelési céljáról és eszközeiről az adott vállalkozás (a Kalenda felhasználója) dönt, ő az adatkezelő; mi az ő megbízásából, az ő utasításai szerint tároljuk és kezeljük azokat. Az ügyfél a jogaival elsősorban az adott vállalkozáshoz fordulhat; ezt mi is segítjük.</p>

      <h2>3. Mely adatokat, milyen célból és jogalappal kezeljük?</h2>

      <h2>3.1. Vállalkozások (előfizetők) adatai – mi vagyunk az adatkezelő</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Adatok</th><td>név, e-mail-cím, jelszó (csak titkosítva, egyirányú kivonatként), vállalkozás neve, címe, telefonszáma, a vállalkozás beállításai, csomag- és előfizetési adatok, bejelentkezési és biztonsági naplóadatok (IP-cím, időpont)</td></tr>
        <tr><th>Cél</th><td>fiók létrehozása és a szolgáltatás nyújtása, kapcsolattartás, az előfizetés kezelése és számlázás, a rendszer biztonsága és hibaelhárítás</td></tr>
        <tr><th>Jogalap</th><td>szerződés teljesítése (GDPR 6. cikk (1) b)); a számlázási és számviteli adatoknál jogi kötelezettség (6. cikk (1) c)); a biztonsági naplózásnál jogos érdek (6. cikk (1) f))</td></tr>
        <tr><th>Megőrzés</th><td>a fiók fennállása alatt; a megszűnés után a számlázási adatokat a számviteli törvény szerint 8 évig, az egyéb adatokat legfeljebb 1 évig vagy a törlési kérelem teljesítéséig őrizzük</td></tr>
      </v-table>

      <h2>3.2. A vállalkozások ügyfeleinek adatai – mi vagyunk az adatfeldolgozó</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Adatok</th><td>név, e-mail-cím, telefonszám, a foglalások (időpont, szolgáltatás, megjegyzés), fizetési állapot, bérlet- és utalványadatok, a vállalkozás által rögzített egyéb ügyféladatok</td></tr>
        <tr><th>Cél</th><td>időpontfoglalás, visszaigazolás és emlékeztető küldése, fizetés lebonyolítása, ügyfélkapcsolat a vállalkozás megbízásából</td></tr>
        <tr><th>Jogalap</th><td>az adatkezelő (a vállalkozás) jogalapja – jellemzően szerződés teljesítése (időpontfoglalás); marketing-üzenetek esetén az ügyfél hozzájárulása</td></tr>
        <tr><th>Megőrzés</th><td>az adatkezelő (vállalkozás) utasítása szerint, a megbízás megszűnéséig; a vállalkozás fiókjának törlésekor az adatokat is töröljük, kivéve, ha jogszabály megőrzésre kötelez</td></tr>
      </v-table>

      <h2>3.3. A weboldal látogatói</h2>
      <p>A weboldal működéséhez szükséges technikai adatokat (IP-cím, böngészőadatok, kérés időpontja) a szerver naplózza biztonsági és hibaelhárítási célból, jogos érdekünk alapján, legfeljebb 90 napig. Analitikai vagy hirdetési követést nem használunk. A tárolt böngészőadatokról a <RouterLink to="/suti">Süti-tájékoztatóban</RouterLink> olvashatsz.</p>

      <h2>4. Adatfeldolgozók és további címzettek</h2>
      <p>Az adatokhoz csak a szolgáltatás nyújtásához szükséges, szerződéses kötelezettségekkel lekötött partnerek férnek hozzá:</p>
      <v-table density="comfortable" class="data">
        <tr><th>RackForest Zrt. (1132 Budapest, Victor Hugo utca 11. 5. em. B05001)</th><td>szerver- és tárhelyszolgáltatás (az alkalmazás és az adatbázis üzemeltetése)</td></tr>
        <tr><th>Stripe Payments Europe Ltd. (Írország)</th><td>bankkártyás fizetések lebonyolítása (előfizetések díja, a vállalkozások ügyfeleinek online fizetése). A Stripe a kártyaadatokat közvetlenül kezeli; a kártyaadatok nem kerülnek a mi rendszereinkbe. A Stripe a fizetések tekintetében önálló adatkezelő is lehet; adatkezelési tájékoztatója: <a href="https://stripe.com/hu/privacy" target="_blank" rel="noopener">stripe.com/hu/privacy</a></td></tr>
        <tr><th>Brevo (Franciaország)</th><td>tranzakciós e-mailek (visszaigazolások, emlékeztetők, jelszó-visszaállítás) küldése</td></tr>
        <tr><th>Billingo / Számlázz.hu</th><td>számlák kiállítása (a Billingo Technologies Zrt. illetve a KBOSS.hu Kft. szolgáltatásán keresztül); a számlázási adatokat a számviteli kötelezettség miatt ők is megőrzik</td></tr>
      </v-table>
      <p>Az adatokat jogszabályi kötelezettség esetén a hatóságok részére is kiadhatjuk. Az adatok kezelése elsősorban az Európai Gazdasági Térségen belül történik; ha harmadik országba kerülne az adat, azt megfelelő garanciák (pl. általános szerződési feltételek, megfelelőségi határozat) mellett tesszük.</p>

      <h2>5. Adatbiztonság</h2>
      <p>Az adatokat titkosított (HTTPS) kapcsolaton kezeljük, a jelszavakat csak egyirányú kivonatként tároljuk, a hozzáférést jogosultságokkal korlátozzuk, a rendszert rendszeresen mentjük, és hibafigyelést alkalmazunk. Adatvédelmi incidens esetén a jogszabályi határidőn belül értesítjük a hatóságot és – ha szükséges – az érintetteket.</p>

      <h2>6. Az érintettek jogai</h2>
      <p>Jogod van:</p>
      <ul>
        <li>tájékoztatást kérni az adataid kezeléséről és másolatot kapni róluk (hozzáférés);</li>
        <li>a pontatlan adatok helyesbítését kérni;</li>
        <li>az adataid törlését kérni („elfeledtetéshez való jog”), ha a kezelésnek nincs további jogalapja;</li>
        <li>az adatkezelés korlátozását kérni;</li>
        <li>tiltakozni a jogos érdeken alapuló adatkezelés ellen;</li>
        <li>kérni az adataid hordozhatóságát;</li>
        <li>a hozzájárulásodat bármikor visszavonni (ez a korábbi adatkezelés jogszerűségét nem érinti).</li>
      </ul>
      <p>Kérelmedet a <b>ristvan98&#64;gmail.com</b> címre küldheted; a kérelmet 30 napon belül megválaszoljuk. Ha ügyfélként egy vállalkozás foglalási oldalán adtál meg adatot, a kérelmedet az adott vállalkozásnak is megküldheted – mi segítünk a teljesítésében.</p>

      <h2>7. Jogorvoslat</h2>
      <p>Ha úgy gondolod, hogy az adataid kezelése jogsértő, panaszt tehetsz a Nemzeti Adatvédelmi és Információszabadság Hatóságnál (NAIH, 1055 Budapest, Falk Miksa utca 9-11., postacím: 1363 Budapest, Pf. 9., <a href="https://www.naih.hu" target="_blank" rel="noopener">www.naih.hu</a>), vagy bírósághoz fordulhatsz, amely a lakóhelyed vagy tartózkodási helyed szerint illetékes törvényszék előtt indítható.</p>

      <h2>8. Módosítások</h2>
      <p>A tájékoztatót módosíthatjuk; a hatályos változat mindig elérhető ezen az oldalon. Lényeges változásról a regisztrált felhasználókat e-mailben értesítjük.</p>
  </LegalLayout>
</template>
