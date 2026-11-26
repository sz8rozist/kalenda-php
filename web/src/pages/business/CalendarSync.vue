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
  <h1 class="m-0 font-display text-[28px] font-extrabold">Naptár-szinkron</h1>
  <p class="mb-5 mt-1 text-muted">Iratkozz fel a foglalásaidra a Google, Apple vagy Outlook naptáradban.</p>

  <div class="card max-w-[720px]">
    <p v-if="error" class="mb-3 text-sm text-red-600">{{ error }}</p>
    <label class="mb-1 block text-sm font-semibold" for="feed">Feliratkozási link (iCal)</label>
    <div class="flex gap-2">
      <input id="feed" class="input flex-1" readonly :value="url" @focus="($event.target as HTMLInputElement).select()" />
      <button type="button" class="btn-primary" :disabled="!url" @click="copy">{{ copied ? 'Másolva' : 'Másolás' }}</button>
    </div>
    <ul class="mb-4 mt-4 list-disc pl-5 text-sm text-ink-2">
      <li><b>Google Naptár:</b> Más naptárak → Hozzáadás → URL-ből, illeszd be a linket.</li>
      <li><b>Apple Naptár:</b> Fájl → Új naptár-feliratkozás.</li>
      <li><b>Outlook:</b> Naptár hozzáadása → Feliratkozás az internetről.</li>
    </ul>
    <p class="mb-4 text-sm text-muted">A feed a következő 180 nap és az elmúlt 30 nap foglalásait, valamint a szabadságokat tartalmazza. A naptáralkalmazás óránként frissíti (a Google akár tovább tart). A link titkos – aki ismeri, látja a foglalásaidat.</p>
    <button type="button" class="btn-ghost" :disabled="busy" @click="regenerate">Új link generálása</button>
  </div>
</template>
