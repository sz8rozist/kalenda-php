<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import PortalAppointmentCard from '@/components/staff/PortalAppointmentCard.vue'
import { api } from '@/lib/api'
import { addDays, startOfWeek, toISO } from '@/lib/dates'
import type { PortalAppointment, PortalCalendar } from '@/types/staffPortal'
import { computed, onMounted, ref, watch } from 'vue'

const weekStart = ref(startOfWeek(new Date()))
const calendar = ref<PortalCalendar | null>(null)
const loading = ref(true)

const days = computed(() => Array.from({ length: 7 }, (_, i) => addDays(weekStart.value, i)))
const DAY_NAMES = ['hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat', 'vasárnap']

async function load() {
  loading.value = true
  const from = toISO(weekStart.value)
  const to = toISO(addDays(weekStart.value, 6))
  calendar.value = await api<PortalCalendar>(`/staff-portal/calendar?from=${from}&to=${to}`)
  loading.value = false
}
onMounted(load)
watch(weekStart, load)

const shift = (weeks: number) => (weekStart.value = addDays(weekStart.value, weeks * 7))
const today = () => (weekStart.value = startOfWeek(new Date()))

function forDay(date: Date): PortalAppointment[] {
  const iso = toISO(date)
  return (calendar.value?.appointments ?? []).filter((a) => a.starts_at.startsWith(iso))
}

function offReason(date: Date): string | null {
  const iso = toISO(date)
  return calendar.value?.leaves.find((l) => l.date_from <= iso && l.date_to >= iso)?.reason ?? null
}

// Áthelyezés / státuszváltás után más napra kerülhet a foglalás – egyszerűbb újratölteni.
const replace = () => void load()

const label = computed(() => `${toISO(weekStart.value).replace(/-/g, '. ')}. – ${toISO(addDays(weekStart.value, 6)).replace(/-/g, '. ')}.`)
</script>

<template>
  <PageHeader title="Naptáram" :subtitle="label">
    <template #actions>
      <button type="button" class="btn-ghost !h-10" @click="shift(-1)">← Előző hét</button>
      <button type="button" class="btn-ghost !h-10" @click="today">Ma</button>
      <button type="button" class="btn-ghost !h-10" @click="shift(1)">Következő hét →</button>
    </template>
  </PageHeader>

  <LoadingSpinner v-if="loading && !calendar" />
  <div v-else class="grid max-w-[820px] gap-5">
    <section v-for="(d, i) in days" :key="toISO(d)">
      <h2 class="mb-2 mt-0 flex flex-wrap items-baseline gap-2 font-display text-lg font-bold">
        {{ DAY_NAMES[i] }} <span class="text-sm font-medium text-muted">{{ toISO(d) }}</span>
        <span v-if="offReason(d)" class="rounded-full bg-warn-soft px-2.5 py-0.5 text-xs font-bold text-warn">{{ offReason(d) }}</span>
      </h2>
      <p v-if="forDay(d).length === 0" class="m-0 text-sm text-muted">Nincs foglalás.</p>
      <div v-else class="grid gap-3">
        <PortalAppointmentCard v-for="a in forDay(d)" :key="a.id" :appointment="a" @changed="replace" />
      </div>
    </section>
  </div>
</template>
