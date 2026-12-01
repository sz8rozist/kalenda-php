<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api, ApiError } from '@/lib/api'
import type { PageInfo } from '@/types/booking'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

interface Entry {
  id: number
  status: 'waiting' | 'notified' | 'booked' | 'expired'
  customer_name: string
  customer_email: string
  customer_phone: string | null
  preferred_date: string | null
  service: { id: number; name: string } | null
  staff: { id: number; name: string } | null
  notified_at: string | null
  created_at: string | null
}

const route = useRoute()
const businessId = route.params.businessId
const STATUS: Record<Entry['status'], string> = { waiting: 'Várakozik', notified: 'Értesítve', booked: 'Lefoglalta', expired: 'Lejárt / törölve' }
const TONE: Record<Entry['status'], string> = { waiting: 'bg-warn-soft text-warning', notified: 'bg-brand-soft text-primary', booked: 'bg-success-soft text-success', expired: 'bg-surface-variant text-medium-emphasis' }

const entries = ref<Entry[]>([])
const counts = ref({ waiting: 0, notified: 0, booked: 0, expired: 0 })
const page = ref<PageInfo>({ size: 25, number: 0, totalElements: 0, totalPages: 0 })
const status = ref<Entry['status'] | ''>('')
const loading = ref(true)
const error = ref('')
const notice = ref('')
const planRequired = ref(false)

async function load(pageNumber = 0) {
  loading.value = true
  try {
    const params = new URLSearchParams({ page: String(pageNumber), size: '25' })
    if (status.value) params.set('status', status.value)
    const res = await api<{ entries: { content: Entry[]; page: PageInfo }; counts: typeof counts.value }>(`/businesses/${businessId}/waitlist?${params}`)
    entries.value = res.entries.content
    page.value = res.entries.page
    counts.value = res.counts
  } catch (e) {
    if (e instanceof ApiError && (e.body as { code?: string } | null)?.code === 'plan_required') planRequired.value = true
    else error.value = e instanceof ApiError ? e.message : 'A várólista nem tölthető be.'
  } finally {
    loading.value = false
  }
}
onMounted(() => load())
watch(status, () => load())

async function act(action: () => Promise<unknown>, success: string) {
  error.value = ''
  notice.value = ''
  try {
    await action()
    notice.value = success
    await load(page.value.number)
  } catch (e) {
    error.value = e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'A művelet nem sikerült.'
  }
}

const notify = (e: Entry) => act(() => api(`/businesses/${businessId}/waitlist/${e.id}/notify`, { method: 'POST' }), `Értesítő elküldve: ${e.customer_email}`)
const remove = (e: Entry) => (window.confirm(`Eltávolítod a várólistáról: ${e.customer_name}?`) ? act(() => api(`/businesses/${businessId}/waitlist/${e.id}`, { method: 'DELETE' }), 'A bejegyzés eltávolítva.') : undefined)

const tabs = computed(() => [
  { key: '' as const, label: 'Összes', count: counts.value.waiting + counts.value.notified + counts.value.booked + counts.value.expired },
  { key: 'waiting' as const, label: STATUS.waiting, count: counts.value.waiting },
  { key: 'notified' as const, label: STATUS.notified, count: counts.value.notified },
  { key: 'booked' as const, label: STATUS.booked, count: counts.value.booked },
  { key: 'expired' as const, label: STATUS.expired, count: counts.value.expired },
])
</script>

<template>
  <PageHeader title="Várólista" subtitle="Akik időpontra várnak. Lemondáskor a legrégebben várakozó automatikusan értesítést kap, és 2 óráig az övé az elsőbbség." />

  <v-card tag="p" v-if="planRequired" class="text-medium-emphasis pa-6">A várólista a csomagodban nem érhető el – válts magasabb csomagra a használatához.</v-card>
  <template v-else>
    <FormMessage :text="error" />
    <FormMessage :text="notice" tone="ok" />

    <nav class="mb-4 d-flex flex-wrap ga-2" aria-label="Szűrés státusz szerint">
      <button
        v-for="t in tabs"
        :key="t.key"
        type="button"
        class="cursor-pointer rounded-pill px-4 py-2 text-body-medium font-weight-medium"
        :class="status === t.key ? 'bc-brand bg-primary text-white' : 'bc-line bg-white'"
        @click="status = t.key"
      >
        {{ t.label }} <span class="op-70">({{ t.count }})</span>
      </button>
    </nav>

    <LoadingSpinner v-if="loading" />
    <v-card tag="p" v-else-if="entries.length === 0" class="text-medium-emphasis pa-6">Nincs bejegyzés.</v-card>
    <v-card v-else class="overflow-x-auto pa-0">
      <v-table density="comfortable">
        <thead>
          <tr class="border-b bc-soft text-medium-emphasis">
            <th class="px-4 py-3 font-weight-medium">Ügyfél</th>
            <th class="px-4 py-3 font-weight-medium">Szolgáltatás</th>
            <th class="px-4 py-3 font-weight-medium">Kívánt nap</th>
            <th class="px-4 py-3 font-weight-medium">Státusz</th>
            <th class="px-4 py-3" />
          </tr>
        </thead>
        <tbody>
          <tr v-for="e in entries" :key="e.id" class="border-b bc-soft last-nb">
            <td class="px-4 py-3"><b>{{ e.customer_name }}</b><br /><span class="text-medium-emphasis">{{ [e.customer_email, e.customer_phone].filter(Boolean).join(' · ') }}</span></td>
            <td class="px-4 py-3">{{ e.service?.name }}<span v-if="e.staff" class="text-medium-emphasis"> · {{ e.staff.name }}</span></td>
            <td class="px-4 py-3">{{ e.preferred_date ?? 'bármikor' }}</td>
            <td class="px-4 py-3"><span class="rounded-pill px-3 py-1 text-body-small font-weight-bold" :class="TONE[e.status]">{{ STATUS[e.status] }}</span></td>
            <td class="text-no-wrap px-4 py-3 text-right">
              <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="e.status === 'waiting'" type="button" @click="notify(e)" class="me-3">Értesítés most</v-btn>
              <v-btn variant="text" size="small" density="comfortable" color="error" v-if="e.status === 'waiting' || e.status === 'notified'" type="button" @click="remove(e)">Eltávolítás</v-btn>
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <Pagination v-if="page.totalPages > 1" :page="page.number" :total-pages="page.totalPages" :total-elements="page.totalElements" label="bejegyzés" @change="load" />
  </template>
</template>
