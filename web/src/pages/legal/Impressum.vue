<script setup lang="ts">
import LegalLayout from '@/components/LegalLayout.vue'
</script>

<template>
  <LegalLayout heading="Impresszum" effective="2026. október 27.">
      <p>A kalenda.hu weboldalt és a Kalenda időpontfoglaló és vállalkozásirányítási szolgáltatást az alábbi egyéni vállalkozó üzemelteti.</p>

      <h2>Szolgáltató adatai</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Név</th><td>Rózsa István Ferenc egyéni vállalkozó</td></tr>
        <tr><th>Székhely</th><td>6724 Szeged, Csongrádi sugárút 122/A 7/18</td></tr>
        <tr><th>Nyilvántartási szám</th><td>55463861</td></tr>
        <tr><th>Adószám</th><td>56772007-1-26</td></tr>
        <tr><th>Adózási státusz</th><td>Alanyi adómentes (AAM)</td></tr>
        <tr><th>E-mail</th><td><a href="mailto:ristvan98&#64;gmail.com">ristvan98&#64;gmail.com</a></td></tr>
        <tr><th>Telefon</th><td><a href="tel:+36301562667">+36 30 156 2667</a></td></tr>
        <tr><th>Weboldal</th><td>www.kalenda.hu</td></tr>
      </v-table>

      <h2>Tárhelyszolgáltató</h2>
      <v-table density="comfortable" class="data">
        <tr><th>Név</th><td>RackForest Zrt.</td></tr>
        <tr><th>Cím</th><td>1132 Budapest, Victor Hugo utca 11. 5. em. B05001</td></tr>
        <tr><th>E-mail</th><td><a href="mailto:info&#64;rackforest.hu">info&#64;rackforest.hu</a></td></tr>
        <tr><th>Telefon</th><td><a href="tel:+3612110044">+36 1 211 0044</a></td></tr>
        <tr><th>Weboldal</th><td><a href="https://www.rackforest.com" target="_blank" rel="noopener">www.rackforest.com</a></td></tr>
      </v-table>

      <h2>Panaszkezelés és jogorvoslat</h2>
      <p>Észrevételeidet, panaszaidat a fenti e-mail-címen vagy telefonszámon jelezheted, amelyet a lehető leghamarabb, legkésőbb 30 napon belül kivizsgálunk és megválaszolunk.</p>
      <p>Adatkezeléssel kapcsolatos panasszal a Nemzeti Adatvédelmi és Információszabadság Hatósághoz (NAIH, 1055 Budapest, Falk Miksa utca 9-11., <a href="https://www.naih.hu" target="_blank" rel="noopener">www.naih.hu</a>) is fordulhatsz.</p>
  </LegalLayout>
</template>
