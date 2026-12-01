<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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

  <div v-if="data" class="d-grid mw-920 ga-5">
    <section class="d-grid ga-5 cols-sm-x809d67">
      <v-card class="text-center pa-6">
        <div class="font-display fs-44 font-weight-bold">{{ data.stats.average.toFixed(1) }}</div>
        <div class="my-1 text-title-large text-warning" aria-hidden="true">{{ stars(Math.round(data.stats.average)) }}</div>
        <div class="text-body-medium text-medium-emphasis">{{ data.stats.count }} értékelés · {{ data.stats.requested }} kérés</div>
      </v-card>
      <v-card class="pa-6">
        <div v-for="n in [5, 4, 3, 2, 1]" :key="n" class="mb-2 d-flex align-center ga-3 text-body-medium">
          <span class="w-12 text-warning">{{ n }} ★</span>
          <div class="h-10px flex-grow-1 overflow-hidden rounded-pill bg-surface-variant"><div class="h-100 rounded-pill bg-warning" :style="{ width: pct(data.stats.distribution[n] ?? 0) + '%' }" /></div>
          <span class="w-8 text-right text-medium-emphasis">{{ data.stats.distribution[n] ?? 0 }}</span>
        </div>
      </v-card>
    </section>

    <v-card tag="form" novalidate @submit.prevent="saveSettings" class="pa-6">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Vélemény-gyűjtés</h2>
      <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
      <FormMessage :text="form.message.value || form.error('reviews_enabled')" />
      <v-checkbox v-model="form.values.reviews_enabled" class="mb-4"><template #label><span><b>Értékelés-kérő levél küldése a lezárt foglalások után</b><br /><span class="text-medium-emphasis">A negatív (1–3 csillagos) értékelés privát marad, és azonnal értesítést kapsz róla.</span></span></template></v-checkbox>
      <v-text-field type="url" label="Google értékelés linkje" :error-messages="form.error('google_review_url')" hint="A 4–5 csillagos vendégeket ide irányítjuk, hogy nyilvánosan is értékeljenek." persistent-hint id="google" v-model="form.values.google_review_url" placeholder="https://g.page/r/…" />
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
    </v-card>

    <section>
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Beérkezett értékelések</h2>
      <v-card tag="p" v-if="data!.reviews.content.length === 0" class="text-medium-emphasis pa-6">Még nem érkezett értékelés.</v-card>
      <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
        <v-card tag="li" v-for="r in data!.reviews.content" :key="r.id" class="pa-4">
          <div class="d-flex flex-wrap align-center justify-space-between ga-2">
            <span class="text-title-medium text-warning" :aria-label="`${r.rating} csillag`">{{ stars(r.rating) }}</span>
            <span class="text-body-small text-medium-emphasis">{{ r.submitted_at?.slice(0, 10) }}</span>
          </div>
          <div class="mt-1 text-body-medium"><b>{{ r.customer_name }}</b> · {{ r.service_name }} · {{ r.staff_name }}</div>
          <p v-if="r.feedback" class="mb-0 mt-2 rounded-lg bg-danger-soft px-3 py-2 text-body-medium font-italic">„{{ r.feedback }}”</p>
        </v-card>
      </ul>
      <Pagination v-if="data!.reviews.page.totalPages > 1" :page="page" :total-pages="data!.reviews.page.totalPages" :total-elements="data!.reviews.page.totalElements" label="vélemény" @change="load" />
    </section>
  </div>
  <LoadingSpinner v-else />
</template>
