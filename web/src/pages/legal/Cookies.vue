<script setup lang="ts">
import LegalLayout from '@/components/LegalLayout.vue'
</script>

<template>
  <LegalLayout heading="Süti-tájékoztató" effective="2026. október 27.">
      <p>A kalenda.hu <b>nem használ marketing-, hirdetési vagy analitikai (követő) sütiket</b>, és nem épít be harmadik féltől származó követőkódot. Ezért nincs szükség süti-hozzájárulási felületre sem.</p>

      <h2>Mit tárolunk a böngésződben?</h2>
      <p>Az oldal működéséhez szükséges, kizárólag technikai célú adatokat tárolunk a böngésződ helyi tárhelyén (süti vagy localStorage). Ezek a szolgáltatás nyújtásához elengedhetetlenek, ezért hozzájárulás nélkül is használhatók.</p>
      <v-table density="comfortable" class="data">
        <tr><th>Munkamenet-azonosító (belépés)</th><td>a belépett állapot megőrzése, hogy ne kelljen minden oldalon újra belépned. Kijelentkezéskor törlődik.</td></tr>
        <tr><th>Vendég-munkamenet</th><td>a „Fiókom” (ügyfél) felület belépési állapota. Kijelentkezéskor törlődik.</td></tr>
        <tr><th>Felület-beállítások</th><td>pl. az oldalsáv menüjének lenyitott / összecsukott állapota, kijelző-beállítások. Személyes adatot nem tartalmaz.</td></tr>
      </v-table>

      <h2>Harmadik felek</h2>
      <p>Online fizetéskor a Stripe fizetési oldalára kerülsz át, amely saját technikai sütiket használhat a csalásmegelőzéshez és a biztonságos fizetéshez. Erről a Stripe tájékoztatójában olvashatsz: <a href="https://stripe.com/hu/cookies-policy/legal" target="_blank" rel="noopener">stripe.com/hu/cookies-policy/legal</a>.</p>

      <h2>A tárolt adatok törlése</h2>
      <p>A böngésződ beállításaiban bármikor törölheted az oldal által tárolt adatokat; ilyenkor a rendszer újra bejelentkezést kér.</p>

      <p>A személyes adatok kezeléséről részletesen az <RouterLink to="/adatkezeles">Adatkezelési tájékoztatóban</RouterLink> olvashatsz.</p>
  </LegalLayout>
</template>
