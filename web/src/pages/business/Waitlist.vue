<script setup lang="ts">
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
const TONE: Record<Entry['status'], string> = { waiting: 'bg-warn-soft text-warn', notified: 'bg-brand-soft text-brand', booked: 'bg-ok-soft text-ok', expired: 'bg-surface-2 text-muted' }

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

  <p v-if="planRequired" class="card text-muted">A várólista a csomagodban nem érhető el – válts magasabb csomagra a használatához.</p>
  <template v-else>
    <FormMessage :text="error" />
    <FormMessage :text="notice" tone="ok" />

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Szűrés státusz szerint">
      <button
        v-for="t in tabs"
        :key="t.key"
        type="button"
        class="cursor-pointer rounded-full border-[1.5px] px-4 py-1.5 text-sm font-semibold"
        :class="status === t.key ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink'"
        @click="status = t.key"
      >
        {{ t.label }} <span class="opacity-70">({{ t.count }})</span>
      </button>
    </nav>

    <LoadingSpinner v-if="loading" />
    <p v-else-if="entries.length === 0" class="card text-muted">Nincs bejegyzés.</p>
    <div v-else class="card overflow-x-auto !p-0">
      <table class="w-full border-collapse text-left text-sm">
        <thead>
          <tr class="border-b border-line-soft text-muted">
            <th class="px-4 py-3 font-semibold">Ügyfél</th>
            <th class="px-4 py-3 font-semibold">Szolgáltatás</th>
            <th class="px-4 py-3 font-semibold">Kívánt nap</th>
            <th class="px-4 py-3 font-semibold">Státusz</th>
            <th class="px-4 py-3" />
          </tr>
        </thead>
        <tbody>
          <tr v-for="e in entries" :key="e.id" class="border-b border-line-soft last:border-0">
            <td class="px-4 py-3"><b>{{ e.customer_name }}</b><br /><span class="text-muted">{{ [e.customer_email, e.customer_phone].filter(Boolean).join(' · ') }}</span></td>
            <td class="px-4 py-3">{{ e.service?.name }}<span v-if="e.staff" class="text-muted"> · {{ e.staff.name }}</span></td>
            <td class="px-4 py-3">{{ e.preferred_date ?? 'bármikor' }}</td>
            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="TONE[e.status]">{{ STATUS[e.status] }}</span></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button v-if="e.status === 'waiting'" type="button" class="mr-3 cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="notify(e)">Értesítés most</button>
              <button v-if="e.status === 'waiting' || e.status === 'notified'" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(e)">Eltávolítás</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
      <button type="button" class="btn-ghost !h-9 !px-4" :disabled="page.number === 0" @click="load(page.number - 1)">← Előző</button>
      <span class="text-muted">{{ page.number + 1 }} / {{ page.totalPages }}</span>
      <button type="button" class="btn-ghost !h-9 !px-4" :disabled="page.number + 1 >= page.totalPages" @click="load(page.number + 1)">Következő →</button>
    </div>
  </template>
</template>
