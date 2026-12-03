<script setup lang="ts">
import { useBusinessStore } from '@/stores/business'
import { computed, ref } from 'vue'

const b = useBusinessStore().current!
const origin = window.location.origin
const embedUrl = `${origin}/embed/${b.slug}`
const mode = ref<'auto' | 'fixed'>('auto')
const height = ref(760)
const copied = ref(false)

const snippet = computed(() =>
  mode.value === 'auto'
    ? `<iframe data-kalenda src="${embedUrl}" title="Időpontfoglalás" style="width:100%;height:760px;border:0" loading="lazy"></iframe>\n<script src="${origin}/embed.js" async><\/script>`
    : `<iframe src="${embedUrl}" title="Időpontfoglalás" style="width:100%;height:${height.value}px;border:0" loading="lazy"></iframe>`,
)

async function copy() {
  try {
    await navigator.clipboard.writeText(snippet.value)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    /* a kódot kézzel is ki lehet jelölni */
  }
}
</script>

<template>
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Beágyazás</h1>
  <p class="mb-5 mt-1 text-medium-emphasis">Tedd a foglalási oldalt a saját weboldaladra: a vendégek az oldaladról maradva foglalhatnak.</p>

  <div class="d-grid ga-5 cols-lg-2">
    <v-card tag="section" class="pa-6">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Beágyazási kód</h2>
      <v-radio-group v-model="mode" class="mb-3">
        <v-radio value="auto">
          <template #label><span><b>Automatikus magasság</b> (ajánlott)<br /><span class="text-medium-emphasis">Egy kis script az iframe-et a tartalomhoz igazítja, nincs belső görgetősáv.</span></span></template>
        </v-radio>
        <v-radio value="fixed">
          <template #label><span><b>Rögzített magasság</b><br /><span class="text-medium-emphasis">Script nélkül; ha a tartalom hosszabb, az iframe-en belül görgethető.</span></span></template>
        </v-radio>
      </v-radio-group>
      <div v-if="mode === 'fixed'" class="mb-3">
        <v-text-field density="compact" hide-details type="number" id="h" v-model.number="height" min="400" max="2000" step="20" class="w-32 mt-0" />
      </div>
      <v-textarea density="compact" hide-details readonly :value="snippet" @focus="($event.target as HTMLTextAreaElement).select()" class="mb-3 h-36 font-mono text-body-small mt-0" />
      <v-btn color="primary" type="button" @click="copy">{{ copied ? 'Másolva' : 'Kód másolása' }}</v-btn>
      <p class="mb-0 mt-4 text-body-medium text-medium-emphasis">
        A bankkártyás előleg fizetése a Stripe oldalán történik (az nem nyílhat meg iframe-ben), a vendég a fizetés után a foglalás-kezelő oldalra érkezik, onnan vissza tud lépni a te oldaladra.
      </p>
    </v-card>

    <v-card tag="section" class="pa-6">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Előnézet</h2>
      <iframe :src="embedUrl" title="Időpontfoglalás előnézet" class="h-620 w-100 rounded-lg border bc-line bg-white" />
      <p class="mb-0 mt-3 text-body-medium text-medium-emphasis">Közvetlen link: <a :href="embedUrl" target="_blank" class="font-weight-medium text-primary">{{ embedUrl }}</a></p>
    </v-card>
  </div>
</template>
