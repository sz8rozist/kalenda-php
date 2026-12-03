<script setup lang="ts">
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { onMounted, ref } from 'vue'

const b = useBusinessStore().current!
const url = ref('')
const copied = ref(false)
const busy = ref(false)
const error = ref('')

onMounted(async () => {
  try {
    url.value = (await api<{ feed_url: string }>(`/businesses/${b.id}/calendar-sync`)).feed_url
  } catch {
    error.value = 'A naptár-link nem tölthető be.'
  }
})

async function copy() {
  try {
    await navigator.clipboard.writeText(url.value)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    error.value = 'A vágólapra másolás nem sikerült – jelöld ki és másold a linket kézzel.'
  }
}

async function regenerate() {
  if (!confirm('Új link készül, a régi megszűnik – a már feliratkozott naptárakban újra fel kell iratkozni. Folytatod?')) return
  busy.value = true
  error.value = ''
  try {
    url.value = (await api<{ feed_url: string }>(`/businesses/${b.id}/calendar-sync/regenerate`, { method: 'POST' })).feed_url
  } catch {
    error.value = 'Az új link létrehozása nem sikerült.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Naptár-szinkron</h1>
  <p class="mb-5 mt-1 text-medium-emphasis">Iratkozz fel a foglalásaidra a Google, Apple vagy Outlook naptáradban.</p>

  <v-card class="mw-720 pa-6">
    <p v-if="error" class="mb-3 text-body-medium text-error">{{ error }}</p>
    <label class="mb-1 d-block text-body-medium font-weight-medium" for="feed">Feliratkozási link (iCal)</label>
    <div class="d-flex ga-2">
      <v-text-field density="compact" hide-details id="feed" readonly :value="url" @focus="($event.target as HTMLInputElement).select()" class="flex-grow-1 mt-0" />
      <v-btn color="primary" type="button" :disabled="!url" @click="copy">{{ copied ? 'Másolva' : 'Másolás' }}</v-btn>
    </div>
    <ul class="mb-4 mt-4 list-disc ps-5 text-body-medium text-medium-emphasis">
      <li><b>Google Naptár:</b> Más naptárak → Hozzáadás → URL-ből, illeszd be a linket.</li>
      <li><b>Apple Naptár:</b> Fájl → Új naptár-feliratkozás.</li>
      <li><b>Outlook:</b> Naptár hozzáadása → Feliratkozás az internetről.</li>
    </ul>
    <p class="mb-4 text-body-medium text-medium-emphasis">A feed a következő 180 nap és az elmúlt 30 nap foglalásait, valamint a szabadságokat tartalmazza. A naptáralkalmazás óránként frissíti (a Google akár tovább tart). A link titkos – aki ismeri, látja a foglalásaidat.</p>
    <v-btn variant="outlined" type="button" :disabled="busy" @click="regenerate">Új link generálása</v-btn>
  </v-card>
</template>
