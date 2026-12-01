<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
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

const ACTION = { created: { label: 'létrehozta', cls: 'bg-success-soft text-success' }, updated: { label: 'módosította', cls: 'bg-brand-soft text-primary' }, deleted: { label: 'törölte', cls: 'bg-danger-soft text-error' } } as Record<string, { label: string; cls: string }>
const ACTOR = { owner: 'Tulajdonos', staff: 'Munkatárs', customer: 'Vendég', system: 'Rendszer' } as Record<string, string>
const SUBJECT = { Expense: 'Kiadás', Product: 'Termék', Payment: 'Pénztári tétel', Appointment: 'Foglalás', PurchaseOrder: 'Beszerzés', LoyaltyTransaction: 'Hűségpont', CustomerPass: 'Bérlet / utalvány', Campaign: 'Kampány' } as Record<string, string>
const show = (v: unknown) => (v === null || v === undefined || v === '' ? '–' : String(v))
</script>

<template>
  <PageHeader title="Tevékenységnapló" :subtitle="data ? `Ki mit módosított – a bejegyzések ${data.retention_days} napig maradnak meg.` : ''" />

  <div class="mb-5 d-flex flex-wrap align-end ga-3">
    <v-select label="Típus" :items="[{ title: 'Mind', value: '' }, ...(data?.subject_types.map((t) => ({ title: `${SUBJECT[t] ?? t}`, value: t })) ?? [])]" v-model="subjectType" class="mt-1 w-44 text-body-medium font-weight-medium" />
    <v-select
      v-model="actor"
      label="Szereplő"
      class="mt-1 w-48"
      :items="[
        { title: 'Mind', value: '' }, { title: 'Tulajdonos', value: 'owner' }, { title: 'Munkatárs', value: 'staff' }, { title: 'Vendég', value: 'customer' }, { title: 'Rendszer', value: 'system' },
        ...(data?.actors.map((a) => ({ title: a.actor_name, value: `user:${a.user_id}` })) ?? []),
      ]"
    />
    <v-text-field label="Keresés" v-model="search" placeholder="elem neve" class="mt-1 w-44 text-body-medium font-weight-medium" />
    <v-text-field type="date" label="Ettől" v-model="from" class="mt-1 w-40 text-body-medium font-weight-medium" />
    <v-text-field type="date" label="Eddig" v-model="to" class="mt-1 w-40 text-body-medium font-weight-medium" />
  </div>

  <LoadingSpinner v-if="!data" />
  <v-card tag="p" v-else-if="data.entries.content.length === 0" class="text-medium-emphasis pa-6">Nincs naplóbejegyzés.</v-card>
  <ul v-else class="ma-0 d-grid list-none ga-2 pa-0">
    <v-card tag="li" v-for="e in data.entries.content" :key="e.id" class="pa-3 text-body-medium">
      <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" :disabled="!e.changes" @click="open = open === e.id ? null : e.id" class="d-flex w-100 flex-wrap align-center justify-space-between ga-2">
        <span>
          <b>{{ e.actor_name ?? ACTOR[e.actor_type] ?? e.actor_type }}</b>
          <span class="mx-1 rounded-pill px-2 py-1 text-body-small font-weight-medium" :class="ACTION[e.action]?.cls">{{ ACTION[e.action]?.label ?? e.action }}</span>
          {{ SUBJECT[e.subject_type] ?? e.subject_type }}<span v-if="e.subject_label" class="text-medium-emphasis"> · {{ e.subject_label }}</span>
        </span>
        <span class="text-body-small text-medium-emphasis">{{ e.created_at.replace('T', ' ').slice(0, 16) }}{{ e.ip ? ' · ' + e.ip : '' }}</span>
      </v-btn>
      <v-table density="comfortable" v-if="open === e.id && e.changes" class="mt-3 text-body-small">
        <thead><tr class="text-medium-emphasis"><th class="py-1 font-weight-medium">Mező</th><th class="py-1 font-weight-medium">Régi</th><th class="py-1 font-weight-medium">Új</th></tr></thead>
        <tbody><tr v-for="(c, field) in e.changes" :key="field" class="border-t bc-soft"><td class="py-1 font-mono">{{ field }}</td><td class="py-1">{{ show(c.old) }}</td><td class="py-1">{{ show(c.new) }}</td></tr></tbody>
      </v-table>
    </v-card>
  </ul>
  <Pagination v-if="data && data.entries.page.totalPages > 1" :page="pageNo" :total-pages="data.entries.page.totalPages" :total-elements="data.entries.page.totalElements" label="bejegyzés" @change="pageNo = $event; load()" />
</template>
