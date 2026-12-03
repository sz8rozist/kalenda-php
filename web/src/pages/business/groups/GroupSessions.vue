<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { addDays, dateOf, parseISO, timeOf, toISO } from '@/lib/dates'
import type { GroupSession, PageInfo } from '@/types/booking'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/business/${businessId}`

const from = ref(toISO(new Date()))
const to = ref(toISO(addDays(new Date(), 90)))
const status = ref('scheduled')
const pageNo = ref(0)
const sessions = ref<GroupSession[]>([])
const page = ref<PageInfo>({ size: 20, number: 0, totalElements: 0, totalPages: 0 })
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = new URLSearchParams({ page: String(pageNo.value), size: '20', from: from.value, to: to.value })
    if (status.value) params.set('status', status.value)
    const res = await api<{ content: GroupSession[]; page: PageInfo }>(`/businesses/${businessId}/group-sessions?${params}`)
    sessions.value = res.content
    page.value = res.page
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  } finally {
    loading.value = false
  }
}
onMounted(load)
watch([from, to, status], () => {
  pageNo.value = 0
  load()
})

const day = (iso: string) => parseISO(dateOf(iso)).toLocaleDateString('hu-HU', { month: 'long', day: 'numeric', weekday: 'long' })
</script>

<template>
  <PageHeader title="Csoportos alkalmak" subtitle="Előre kiírt, létszámkorlátos alkalmak – az ügyfelek a foglalási oldalon jelentkezhetnek.">
    <template #actions>
      <v-btn color="primary" :to="`${base}/group-sessions/create`" prepend-icon="$plus">Új alkalom</v-btn>
    </template>
  </PageHeader>

  <div class="mb-5 d-flex flex-wrap align-end ga-3">
    <v-text-field type="date" label="Ettől" v-model="from" class="mt-1 w-44 text-body-medium font-weight-medium" />
    <v-text-field type="date" label="Eddig" v-model="to" class="mt-1 w-44 text-body-medium font-weight-medium" />
    <v-select label="Állapot" :items="[{ title: 'Kiírt', value: 'scheduled' }, { title: 'Lemondott', value: 'cancelled' }, { title: 'Mind', value: '' }]" v-model="status" class="mt-1 w-44 text-body-medium font-weight-medium" />
  </div>

  <FormMessage :text="error" />
  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="sessions.length === 0" class="text-medium-emphasis pa-6">Ebben az időszakban nincs alkalom.</v-card>
  <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
    <li v-for="g in sessions" :key="g.id">
      <v-card :to="`${base}/group-sessions/${g.id}`" :class="{ 'op-60': g.status === 'cancelled' }" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4 text-decoration-none">
        <div class="d-flex align-center ga-3">
          <span class="h-10 w-6 rounded-pill" :style="{ background: g.service?.color }" aria-hidden="true" />
          <div>
            <b>{{ g.service?.name }}</b>
            <span v-if="g.status === 'cancelled'" class="ms-2 rounded-pill bg-danger-soft px-2 py-1 text-body-small font-weight-medium text-error">lemondva</span>
            <div class="text-body-medium text-medium-emphasis">{{ day(g.starts_at) }}, {{ timeOf(g.starts_at) }}–{{ timeOf(g.ends_at) }} · {{ g.staff?.name }}</div>
          </div>
        </div>
        <div class="text-right text-body-medium">
          <b>{{ g.booked }} / {{ g.capacity }}</b> fő<br />
          <span class="text-medium-emphasis">{{ formatHuf(g.price_huf) }}</span>
        </div>
      </v-card>
    </li>
  </ul>

  <Pagination v-if="page.totalPages > 1" :page="pageNo" :total-pages="page.totalPages" :total-elements="page.totalElements" label="alkalom" @change="pageNo = $event; load()" />
</template>
