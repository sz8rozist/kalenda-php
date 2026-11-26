<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { PageInfo } from '@/types/booking'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface Row {
  id: number
  rating: number
  feedback: string | null
  customer_name: string
  service_name: string
  staff_name: string
  submitted_at: string | null
}
interface Listing {
  reviews: { content: Row[]; page: PageInfo }
  settings: { reviews_enabled: boolean; google_review_url: string | null }
  stats: { count: number; average: number; requested: number; distribution: Record<string, number> }
}

const route = useRoute()
const businessId = route.params.businessId
const data = ref<Listing | null>(null)
const page = ref(0)
const saved = ref(false)
const form = useForm({ reviews_enabled: false, google_review_url: '' })

async function load(pageNumber = 0) {
  data.value = await api<Listing>(`/businesses/${businessId}/reviews?page=${pageNumber}&size=20`)
  page.value = pageNumber
  form.values.reviews_enabled = data.value.settings.reviews_enabled
  form.values.google_review_url = data.value.settings.google_review_url ?? ''
}
onMounted(() => load())

async function saveSettings() {
  saved.value = false
  const ok = await form.submit(async () => {
    await api(`/businesses/${businessId}/reviews/settings`, {
      method: 'PUT',
      json: { reviews_enabled: form.values.reviews_enabled, google_review_url: form.values.google_review_url || null },
    })
  })
  saved.value = ok
  if (ok) await load(page.value)
}

const stars = (n: number) => '★'.repeat(n) + '☆'.repeat(5 - n)
const pct = (n: number) => (data.value && data.value.stats.count ? Math.round((n / data.value.stats.count) * 100) : 0)
</script>

<template>
  <PageHeader title="Vélemények" subtitle="A foglalás után kiküldött értékelés-kérések eredménye." />

  <div v-if="data" class="grid max-w-[920px] gap-5">
    <section class="grid gap-5 sm:grid-cols-[220px_1fr]">
      <div class="card text-center">
        <div class="font-display text-[44px] font-extrabold leading-none">{{ data.stats.average.toFixed(1) }}</div>
        <div class="my-1 text-xl text-warn" aria-hidden="true">{{ stars(Math.round(data.stats.average)) }}</div>
        <div class="text-sm text-muted">{{ data.stats.count }} értékelés · {{ data.stats.requested }} kérés</div>
      </div>
      <div class="card">
        <div v-for="n in [5, 4, 3, 2, 1]" :key="n" class="mb-1.5 flex items-center gap-3 text-sm">
          <span class="w-12 text-warn">{{ n }} ★</span>
          <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-warn" :style="{ width: pct(data.stats.distribution[n] ?? 0) + '%' }" /></div>
          <span class="w-8 text-right text-muted">{{ data.stats.distribution[n] ?? 0 }}</span>
        </div>
      </div>
    </section>

    <form class="card" novalidate @submit.prevent="saveSettings">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Vélemény-gyűjtés</h2>
      <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
      <FormMessage :text="form.message.value || form.error('reviews_enabled')" />
      <label class="mb-4 flex items-start gap-2.5 text-sm">
        <input v-model="form.values.reviews_enabled" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
        <span><b>Értékelés-kérő levél küldése a lezárt foglalások után</b><br /><span class="text-muted">A negatív (1–3 csillagos) értékelés privát marad, és azonnal értesítést kapsz róla.</span></span>
      </label>
      <FormField label="Google értékelés linkje" for="google" :error="form.error('google_review_url')" hint="A 4–5 csillagos vendégeket ide irányítjuk, hogy nyilvánosan is értékeljenek.">
        <input id="google" v-model="form.values.google_review_url" class="input" type="url" placeholder="https://g.page/r/…" />
      </FormField>
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
    </form>

    <section>
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Beérkezett értékelések</h2>
      <p v-if="data.reviews.content.length === 0" class="card text-muted">Még nem érkezett értékelés.</p>
      <ul v-else class="m-0 grid list-none gap-3 p-0">
        <li v-for="r in data.reviews.content" :key="r.id" class="card !p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-lg text-warn" :aria-label="`${r.rating} csillag`">{{ stars(r.rating) }}</span>
            <span class="text-xs text-muted">{{ r.submitted_at?.slice(0, 10) }}</span>
          </div>
          <div class="mt-1 text-sm"><b>{{ r.customer_name }}</b> · {{ r.service_name }} · {{ r.staff_name }}</div>
          <p v-if="r.feedback" class="mb-0 mt-2 rounded-xl bg-danger-soft/50 px-3 py-2 text-sm italic">„{{ r.feedback }}”</p>
        </li>
      </ul>
      <div v-if="data.reviews.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
        <button type="button" class="btn-ghost !h-9 !px-4" :disabled="page === 0" @click="load(page - 1)">← Előző</button>
        <span class="text-muted">{{ page + 1 }} / {{ data.reviews.page.totalPages }}</span>
        <button type="button" class="btn-ghost !h-9 !px-4" :disabled="page + 1 >= data.reviews.page.totalPages" @click="load(page + 1)">Következő →</button>
      </div>
    </section>
  </div>
  <LoadingSpinner v-else />
</template>
