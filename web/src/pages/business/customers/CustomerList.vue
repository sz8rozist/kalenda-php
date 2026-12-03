<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { dateOf } from '@/lib/dates'
import { formatHuf } from '@/types/offering'
import type { CustomerListing } from '@/types/customer'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/business/${businessId}`

const search = ref('')
const pageNo = ref(0)
const data = ref<CustomerListing | null>(null)
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = new URLSearchParams({ page: String(pageNo.value), size: '20' })
    if (search.value.trim()) params.set('search', search.value.trim())
    data.value = await api<CustomerListing>(`/businesses/${businessId}/customers?${params}`)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  } finally {
    loading.value = false
  }
}
onMounted(load)

// Gépelés közben késleltetve keres.
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    pageNo.value = 0
    load()
  }, 300)
})

const flagged = (noShows: number) => data.value?.no_show_threshold != null && noShows >= data.value.no_show_threshold
</script>

<template>
  <PageHeader title="Ügyfelek" subtitle="Mindenki, akinek volt foglalása nálad – statisztikával és belső jegyzettel." />

  <v-text-field density="compact" hide-details type="search" label="Keresés" v-model="search" placeholder="Keresés név, e-mail vagy telefon szerint" aria-label="Keresés" class="mb-5 mw-420 mt-0" />

  <FormMessage :text="error" />
  <LoadingSpinner v-if="loading && !data" />
  <v-card tag="p" v-else-if="data && data.customers.content.length === 0" class="text-medium-emphasis pa-6">Nincs találat.</v-card>
  <v-card v-else-if="data" class="overflow-x-auto pa-0">
    <v-table density="comfortable">
      <thead>
        <tr class="border-b bc-soft text-medium-emphasis">
          <th class="px-4 py-3 font-weight-medium">Ügyfél</th>
          <th class="px-4 py-3 font-weight-medium">Foglalás</th>
          <th class="px-4 py-3 font-weight-medium">Teljesített</th>
          <th class="px-4 py-3 font-weight-medium">Nem jelent meg</th>
          <th class="px-4 py-3 font-weight-medium">Költés</th>
          <th class="px-4 py-3 font-weight-medium">Utolsó látogatás</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="c in data.customers.content" :key="c.id" class="border-b bc-soft last-nb">
          <td class="px-4 py-3">
            <RouterLink :to="`${base}/customers/${c.id}`" class="font-weight-medium text-primary text-decoration-none">{{ c.name }}</RouterLink>
            <div class="text-medium-emphasis">{{ [c.email, c.phone].filter(Boolean).join(' · ') }}</div>
          </td>
          <td class="px-4 py-3">{{ c.total_count }}<span v-if="c.upcoming_count" class="ms-1 text-body-small text-medium-emphasis">({{ c.upcoming_count }} közelgő)</span></td>
          <td class="px-4 py-3">{{ c.completed_count }}</td>
          <td class="px-4 py-3" :class="{ 'font-weight-bold text-error': flagged(c.no_show_count) }">{{ c.no_show_count }}</td>
          <td class="px-4 py-3">{{ formatHuf(c.total_spent_huf) }}</td>
          <td class="px-4 py-3">{{ c.last_visit_at ? dateOf(c.last_visit_at) : '–' }}</td>
        </tr>
      </tbody>
    </v-table>
  </v-card>

  <Pagination v-if="data && data.customers.page.totalPages > 1" :page="pageNo" :total-pages="data.customers.page.totalPages" :total-elements="data.customers.page.totalElements" label="ügyfél" @change="pageNo = $event; load()" />
</template>
