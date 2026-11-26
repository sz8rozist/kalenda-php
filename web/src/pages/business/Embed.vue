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
  <h1 class="m-0 font-display text-[28px] font-extrabold">Beágyazás</h1>
  <p class="mb-5 mt-1 text-muted">Tedd a foglalási oldalt a saját weboldaladra: a vendégek az oldaladról maradva foglalhatnak.</p>

  <div class="grid gap-5 lg:grid-cols-2">
    <section class="card">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Beágyazási kód</h2>
      <div class="mb-3 flex flex-col gap-2 text-sm">
        <label class="flex items-start gap-2.5">
          <input v-model="mode" type="radio" value="auto" class="mt-0.5 accent-brand" />
          <span><b>Automatikus magasság</b> (ajánlott)<br /><span class="text-muted">Egy kis script az iframe-et a tartalomhoz igazítja, nincs belső görgetősáv.</span></span>
        </label>
        <label class="flex items-start gap-2.5">
          <input v-model="mode" type="radio" value="fixed" class="mt-0.5 accent-brand" />
          <span><b>Rögzített magasság</b><br /><span class="text-muted">Script nélkül; ha a tartalom hosszabb, az iframe-en belül görgethető.</span></span>
        </label>
      </div>
      <div v-if="mode === 'fixed'" class="mb-3">
        <label class="label" for="h">Magasság (px)</label>
        <input id="h" v-model.number="height" type="number" min="400" max="2000" step="20" class="input !w-32" />
      </div>
      <textarea class="input mb-3 h-36 font-mono text-xs" readonly :value="snippet" @focus="($event.target as HTMLTextAreaElement).select()" />
      <button type="button" class="btn-primary" @click="copy">{{ copied ? 'Másolva' : 'Kód másolása' }}</button>
      <p class="mb-0 mt-4 text-sm text-muted">
        A bankkártyás előleg fizetése a Stripe oldalán történik (az nem nyílhat meg iframe-ben), a vendég a fizetés után a foglalás-kezelő oldalra érkezik, onnan vissza tud lépni a te oldaladra.
      </p>
    </section>

    <section class="card">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Előnézet</h2>
      <iframe :src="embedUrl" title="Időpontfoglalás előnézet" class="h-[620px] w-full rounded-xl border border-line bg-white" />
      <p class="mb-0 mt-3 text-sm text-muted">Közvetlen link: <a :href="embedUrl" target="_blank" class="font-semibold text-brand">{{ embedUrl }}</a></p>
    </section>
  </div>
</template>
