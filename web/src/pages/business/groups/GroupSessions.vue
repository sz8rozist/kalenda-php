<script setup lang="ts">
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
      <RouterLink :to="`${base}/group-sessions/create`" class="btn-primary no-underline">Új alkalom</RouterLink>
    </template>
  </PageHeader>

  <div class="mb-5 flex flex-wrap items-end gap-3">
    <label class="text-sm font-semibold">Ettől<input v-model="from" type="date" class="input mt-1 !w-44" /></label>
    <label class="text-sm font-semibold">Eddig<input v-model="to" type="date" class="input mt-1 !w-44" /></label>
    <label class="text-sm font-semibold">
      Állapot
      <select v-model="status" class="input mt-1 !w-44">
        <option value="scheduled">Kiírt</option>
        <option value="cancelled">Lemondott</option>
        <option value="">Mind</option>
      </select>
    </label>
  </div>

  <FormMessage :text="error" />
  <LoadingSpinner v-if="loading" />
  <p v-else-if="sessions.length === 0" class="card text-muted">Ebben az időszakban nincs alkalom.</p>
  <ul v-else class="m-0 grid list-none gap-3 p-0">
    <li v-for="g in sessions" :key="g.id">
      <RouterLink :to="`${base}/group-sessions/${g.id}`" class="card flex flex-wrap items-center justify-between gap-3 !p-4 text-ink no-underline hover:border-brand" :class="{ 'opacity-60': g.status === 'cancelled' }">
        <div class="flex items-center gap-3">
          <span class="h-10 w-1.5 rounded-full" :style="{ background: g.service?.color }" aria-hidden="true" />
          <div>
            <b>{{ g.service?.name }}</b>
            <span v-if="g.status === 'cancelled'" class="ml-2 rounded-full bg-danger-soft px-2 py-0.5 text-xs font-semibold text-danger">lemondva</span>
            <div class="text-sm text-muted">{{ day(g.starts_at) }}, {{ timeOf(g.starts_at) }}–{{ timeOf(g.ends_at) }} · {{ g.staff?.name }}</div>
          </div>
        </div>
        <div class="text-right text-sm">
          <b>{{ g.booked }} / {{ g.capacity }}</b> fő<br />
          <span class="text-muted">{{ formatHuf(g.price_huf) }}</span>
        </div>
      </RouterLink>
    </li>
  </ul>

  <div v-if="page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
    <span class="text-muted">{{ page.number + 1 }} / {{ page.totalPages }}</span>
    <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= page.totalPages" @click="pageNo++; load()">Következő →</button>
  </div>
</template>
