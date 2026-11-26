<script setup lang="ts">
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

  <input v-model="search" class="input mb-5 max-w-[420px]" type="search" placeholder="Keresés név, e-mail vagy telefon szerint" aria-label="Keresés" />

  <FormMessage :text="error" />
  <LoadingSpinner v-if="loading && !data" />
  <p v-else-if="data && data.customers.content.length === 0" class="card text-muted">Nincs találat.</p>
  <div v-else-if="data" class="card overflow-x-auto !p-0">
    <table class="w-full border-collapse text-left text-sm">
      <thead>
        <tr class="border-b border-line-soft text-muted">
          <th class="px-4 py-3 font-semibold">Ügyfél</th>
          <th class="px-4 py-3 font-semibold">Foglalás</th>
          <th class="px-4 py-3 font-semibold">Teljesített</th>
          <th class="px-4 py-3 font-semibold">Nem jelent meg</th>
          <th class="px-4 py-3 font-semibold">Költés</th>
          <th class="px-4 py-3 font-semibold">Utolsó látogatás</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="c in data.customers.content" :key="c.id" class="border-b border-line-soft last:border-0">
          <td class="px-4 py-3">
            <RouterLink :to="`${base}/customers/${c.id}`" class="font-semibold text-brand no-underline">{{ c.name }}</RouterLink>
            <div class="text-muted">{{ [c.email, c.phone].filter(Boolean).join(' · ') }}</div>
          </td>
          <td class="px-4 py-3">{{ c.total_count }}<span v-if="c.upcoming_count" class="ml-1 text-xs text-muted">({{ c.upcoming_count }} közelgő)</span></td>
          <td class="px-4 py-3">{{ c.completed_count }}</td>
          <td class="px-4 py-3" :class="{ 'font-bold text-danger': flagged(c.no_show_count) }">{{ c.no_show_count }}</td>
          <td class="px-4 py-3">{{ formatHuf(c.total_spent_huf) }}</td>
          <td class="px-4 py-3">{{ c.last_visit_at ? dateOf(c.last_visit_at) : '–' }}</td>
        </tr>
      </tbody>
    </table>
  </div>

  <div v-if="data && data.customers.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
    <span class="text-muted">{{ data.customers.page.number + 1 }} / {{ data.customers.page.totalPages }} · {{ data.customers.page.totalElements }} ügyfél</span>
    <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= data.customers.page.totalPages" @click="pageNo++; load()">Következő →</button>
  </div>
</template>
