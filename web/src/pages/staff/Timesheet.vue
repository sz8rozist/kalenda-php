<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import { usePaged } from '@/composables/usePaged'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import type { PortalTimesheet } from '@/types/staffPortal'
import { computed, onMounted, ref, watch } from 'vue'

const month = ref(new Date().toISOString().slice(0, 7))
const data = ref<PortalTimesheet | null>(null)

async function load() {
  data.value = await api<PortalTimesheet>(`/staff-portal/timesheet?month=${month.value}`)
}
onMounted(load)
watch(month, load)

const hours = (min: number | null) => (min === null ? '–' : `${Math.floor(min / 60)} ó ${String(min % 60).padStart(2, '0')} p`)
const stamp = (iso: string | null) => (iso ? `${iso.slice(5, 10).replace('-', '. ')}. ${iso.slice(11, 16)}` : 'nyitott')
const summary = computed(() =>
  data.value
    ? [
        { label: 'Beosztás szerint', value: hours(data.value.planned_minutes) },
        { label: 'Becsekkolt idő', value: hours(data.value.clocked_minutes) },
        { label: 'Foglalások szerint', value: hours(data.value.appointment_minutes) },
      ]
    : [],
)

// Kliensoldali lapozás (a szerver az egész listát adja)
const { page: svcPage, items: svcItems, total: svcTotal, totalPages: svcPages } = usePaged(computed(() => data.value?.entries), 15)
</script>

<template>
  <PageHeader title="Munkaidőm" subtitle="A havi munkaidő-összesítőd és a műszakjaid.">
    <template #actions><input v-model="month" type="month" class="input !h-10" /></template>
  </PageHeader>

  <template v-if="data">
    <div class="mb-5 grid max-w-[760px] gap-3 sm:grid-cols-3">
      <div v-for="s in summary" :key="s.label" class="card !p-4">
        <div class="text-sm text-muted">{{ s.label }}</div>
        <div class="font-display text-2xl font-extrabold">{{ s.value }}</div>
      </div>
    </div>

    <p v-if="data.entries.length === 0" class="card max-w-[760px] text-muted">Ebben a hónapban még nincs műszakod.</p>
    <section v-else class="card max-w-[760px] overflow-x-auto">
      <table class="w-full border-collapse text-left text-sm">
        <thead><tr class="text-muted"><th class="py-2">Be</th><th>Ki</th><th>Szünet</th><th>Ledolgozott</th></tr></thead>
        <tbody>
          <tr v-for="e in svcItems" :key="e.id" class="border-t border-line-soft">
            <td class="py-2">{{ stamp(e.clock_in_at) }}</td>
            <td>{{ stamp(e.clock_out_at) }}</td>
            <td>{{ e.break_minutes }} p</td>
            <td>{{ hours(e.worked_minutes) }}</td>
          </tr>
        </tbody>
      </table>
      <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="bejegyzés" @change="svcPage = $event" />
    </section>
  </template>
  <LoadingSpinner v-else />
</template>
