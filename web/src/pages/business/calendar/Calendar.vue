<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import AppointmentTable from '@/components/calendar/AppointmentTable.vue'
import CalendarAgenda from '@/components/calendar/CalendarAgenda.vue'
import CalendarMonth from '@/components/calendar/CalendarMonth.vue'
import CalendarWeek from '@/components/calendar/CalendarWeek.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { addDays, addMonths, monthGrid, monthLabel, startOfWeek, toISO, weekDays } from '@/lib/dates'
import { useBusinessStore } from '@/stores/business'
import type { CalendarData } from '@/types/booking'
import type { Staff } from '@/types/offering'
import { ChevronLeft, ChevronRight, Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

type View = 'month' | 'week' | 'list' | 'table'

const route = useRoute()
const router = useRouter()
const business = useBusinessStore()
const businessId = route.params.businessId as string
const base = `/business/${businessId}`

const VIEWS: { key: View; label: string }[] = [
  { key: 'month', label: 'Hónap' },
  { key: 'week', label: 'Hét' },
  { key: 'list', label: 'Lista' },
  { key: 'table', label: 'Táblázat' },
]

const view = ref<View>('month')
const cursor = ref(new Date())
const staff = ref<Staff[]>([])
const staffFilter = ref<number | ''>('')
const showCancelled = ref(false)
const raw = ref<CalendarData>({ appointments: [], leaves: [], closures: [] })
const loading = ref(false)
const team = computed(() => !business.current?.is_solo)

/** A lekérdezett időszak: a hónap-rács / hét / hónap (lista). */
const range = computed(() => {
  if (view.value === 'week') {
    const days = weekDays(cursor.value)
    return { from: days[0]!, to: days[6]! }
  }
  if (view.value === 'month') {
    const grid = monthGrid(cursor.value)
    return { from: grid[0]!, to: grid[41]! }
  }
  return { from: new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1), to: new Date(cursor.value.getFullYear(), cursor.value.getMonth() + 1, 0) }
})

async function load() {
  if (view.value === 'table') return
  loading.value = true
  try {
    raw.value = await api<CalendarData>(`/businesses/${businessId}/calendar?from=${toISO(range.value.from)}&to=${toISO(range.value.to)}`)
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  if (team.value) staff.value = (await api<Staff[]>(`/businesses/${businessId}/staff`)).filter((s) => s.kind === 'person')
  await load()
})
watch([view, cursor], load)

const data = computed<CalendarData>(() => ({
  appointments: raw.value.appointments.filter(
    (a) => (staffFilter.value === '' || a.staff_id === staffFilter.value) && (showCancelled.value || (a.status !== 'cancelled' && a.status !== 'no_show')),
  ),
  leaves: raw.value.leaves.filter((l) => staffFilter.value === '' || l.staff?.id === staffFilter.value),
  closures: raw.value.closures,
}))

const title = computed(() => {
  if (view.value === 'week') {
    const days = weekDays(cursor.value)
    return `${toISO(days[0]!)} – ${toISO(days[6]!)}`
  }
  return monthLabel(cursor.value)
})

function step(direction: -1 | 1) {
  cursor.value = view.value === 'week' ? addDays(startOfWeek(cursor.value), 7 * direction) : addMonths(cursor.value, direction)
}

const open = (id: number) => router.push(`${base}/appointments/${id}`)
const create = (date: string) => router.push({ path: `${base}/appointments/create`, query: { date } })
</script>

<template>
  <PageHeader title="Naptár" subtitle="Foglalások, szabadnapok és zárvatartások.">
    <template #actions>
      <RouterLink :to="`${base}/appointments/create`" class="btn-primary no-underline"><Plus :size="18" /> Új foglalás</RouterLink>
    </template>
  </PageHeader>

  <div class="mb-4 flex flex-wrap items-center gap-3">
    <div role="tablist" class="inline-flex overflow-hidden rounded-xl border border-line bg-white">
      <button
        v-for="v in VIEWS"
        :key="v.key"
        type="button"
        role="tab"
        :aria-selected="view === v.key"
        class="cursor-pointer border-0 px-4 py-2 text-sm font-semibold"
        :class="view === v.key ? 'bg-brand text-white' : 'bg-white text-ink'"
        @click="view = v.key"
      >
        {{ v.label }}
      </button>
    </div>

    <template v-if="view !== 'table'">
      <div class="inline-flex items-center gap-1">
        <button type="button" class="btn-ghost !h-10 !px-3" aria-label="Előző" @click="step(-1)"><ChevronLeft :size="18" /></button>
        <button type="button" class="btn-ghost !h-10 !px-4 !text-sm" @click="cursor = new Date()">Ma</button>
        <button type="button" class="btn-ghost !h-10 !px-3" aria-label="Következő" @click="step(1)"><ChevronRight :size="18" /></button>
      </div>
      <h2 class="m-0 font-display text-xl font-bold">{{ title }}</h2>

      <select v-if="team" v-model="staffFilter" class="input !h-10 !w-48" aria-label="Munkatárs szűrő">
        <option value="">Minden munkatárs</option>
        <option v-for="s in staff" :key="s.id" :value="s.id">{{ s.name }}</option>
      </select>
      <label class="flex items-center gap-2 text-sm"><input v-model="showCancelled" type="checkbox" class="size-[18px] accent-brand" /> Lemondottak is</label>
    </template>
  </div>

  <AppointmentTable v-if="view === 'table'" :business-id="businessId" />
  <template v-else>
    <LoadingSpinner v-if="loading" size="sm" />
    <CalendarMonth v-if="view === 'month'" :cursor="cursor" :data="data" @open="open" @create="create" />
    <CalendarWeek v-else-if="view === 'week'" :cursor="cursor" :data="data" @open="open" @create="create" />
    <CalendarAgenda v-else :data="data" @open="open" />
  </template>
</template>
