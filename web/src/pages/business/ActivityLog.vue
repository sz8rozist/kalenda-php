<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import type { PageInfo } from '@/types/booking'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

interface Entry {
  id: number
  actor_type: string
  actor_name: string | null
  action: 'created' | 'updated' | 'deleted' | string
  subject_type: string
  subject_label: string | null
  changes: Record<string, { old?: unknown; new?: unknown }> | null
  ip: string | null
  created_at: string
}
interface Listing {
  entries: { content: Entry[]; page: PageInfo }
  subject_types: string[]
  actors: { user_id: number; actor_name: string | null }[]
  retention_days: number
}

const route = useRoute()
const businessId = route.params.businessId
const data = ref<Listing | null>(null)
const pageNo = ref(0)
const subjectType = ref('')
const actor = ref('')
const search = ref('')
const from = ref('')
const to = ref('')
const open = ref<number | null>(null)

async function load() {
  const params = new URLSearchParams({ page: String(pageNo.value) })
  for (const [k, v] of [['subject_type', subjectType.value], ['actor', actor.value], ['search', search.value], ['date_from', from.value], ['date_to', to.value]]) if (v) params.set(k!, v!)
  data.value = await api<Listing>(`/businesses/${businessId}/activity-log?${params}`)
}
onMounted(load)
let timer: ReturnType<typeof setTimeout> | undefined
watch([subjectType, actor, search, from, to], () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    pageNo.value = 0
    load()
  }, 300)
})

const ACTION = { created: { label: 'létrehozta', cls: 'bg-ok-soft text-ok' }, updated: { label: 'módosította', cls: 'bg-brand-soft text-brand' }, deleted: { label: 'törölte', cls: 'bg-danger-soft text-danger' } } as Record<string, { label: string; cls: string }>
const ACTOR = { owner: 'Tulajdonos', staff: 'Munkatárs', customer: 'Vendég', system: 'Rendszer' } as Record<string, string>
const SUBJECT = { Expense: 'Kiadás', Product: 'Termék', Payment: 'Pénztári tétel', Appointment: 'Foglalás', PurchaseOrder: 'Beszerzés', LoyaltyTransaction: 'Hűségpont', CustomerPass: 'Bérlet / utalvány', Campaign: 'Kampány' } as Record<string, string>
const show = (v: unknown) => (v === null || v === undefined || v === '' ? '–' : String(v))
</script>

<template>
  <PageHeader title="Tevékenységnapló" :subtitle="data ? `Ki mit módosított – a bejegyzések ${data.retention_days} napig maradnak meg.` : ''" />

  <div class="mb-5 flex flex-wrap items-end gap-3">
    <label class="text-sm font-semibold">Típus<select v-model="subjectType" class="input mt-1 !w-44"><option value="">Mind</option><option v-for="t in data?.subject_types" :key="t" :value="t">{{ SUBJECT[t] ?? t }}</option></select></label>
    <label class="text-sm font-semibold">Szereplő
      <select v-model="actor" class="input mt-1 !w-48">
        <option value="">Mind</option><option value="owner">Tulajdonos</option><option value="staff">Munkatárs</option><option value="customer">Vendég</option><option value="system">Rendszer</option>
        <option v-for="a in data?.actors" :key="a.user_id" :value="`user:${a.user_id}`">{{ a.actor_name }}</option>
      </select>
    </label>
    <label class="text-sm font-semibold">Keresés<input v-model="search" class="input mt-1 !w-44" placeholder="elem neve" /></label>
    <label class="text-sm font-semibold">Ettől<input v-model="from" type="date" class="input mt-1 !w-40" /></label>
    <label class="text-sm font-semibold">Eddig<input v-model="to" type="date" class="input mt-1 !w-40" /></label>
  </div>

  <LoadingSpinner v-if="!data" />
  <p v-else-if="data.entries.content.length === 0" class="card text-muted">Nincs naplóbejegyzés.</p>
  <ul v-else class="m-0 grid list-none gap-2 p-0">
    <li v-for="e in data.entries.content" :key="e.id" class="card !p-3 text-sm">
      <button type="button" class="flex w-full cursor-pointer flex-wrap items-center justify-between gap-2 border-0 bg-transparent p-0 text-left" :disabled="!e.changes" @click="open = open === e.id ? null : e.id">
        <span>
          <b>{{ e.actor_name ?? ACTOR[e.actor_type] ?? e.actor_type }}</b>
          <span class="mx-1 rounded-full px-2 py-0.5 text-xs font-semibold" :class="ACTION[e.action]?.cls">{{ ACTION[e.action]?.label ?? e.action }}</span>
          {{ SUBJECT[e.subject_type] ?? e.subject_type }}<span v-if="e.subject_label" class="text-muted"> · {{ e.subject_label }}</span>
        </span>
        <span class="text-xs text-muted">{{ e.created_at.replace('T', ' ').slice(0, 16) }}{{ e.ip ? ' · ' + e.ip : '' }}</span>
      </button>
      <table v-if="open === e.id && e.changes" class="mt-3 w-full border-collapse text-left text-xs">
        <thead><tr class="text-muted"><th class="py-1 font-semibold">Mező</th><th class="py-1 font-semibold">Régi</th><th class="py-1 font-semibold">Új</th></tr></thead>
        <tbody><tr v-for="(c, field) in e.changes" :key="field" class="border-t border-line-soft"><td class="py-1 font-mono">{{ field }}</td><td class="py-1">{{ show(c.old) }}</td><td class="py-1">{{ show(c.new) }}</td></tr></tbody>
      </table>
    </li>
  </ul>
  <div v-if="data && data.entries.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
    <span class="text-muted">{{ data.entries.page.number + 1 }} / {{ data.entries.page.totalPages }}</span>
    <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= data.entries.page.totalPages" @click="pageNo++; load()">Következő →</button>
  </div>
</template>
