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
    <template #actions><v-text-field density="compact" hide-details type="month" v-model="month" class="h-10 mt-0" /></template>
  </PageHeader>

  <template v-if="data">
    <div class="mb-5 d-grid mw-760 ga-3 cols-sm-3">
      <v-card v-for="s in summary" :key="s.label" class="pa-4">
        <div class="text-body-medium text-medium-emphasis">{{ s.label }}</div>
        <div class="font-display text-headline-small font-weight-bold">{{ s.value }}</div>
      </v-card>
    </div>

    <v-card tag="p" v-if="data.entries.length === 0" class="mw-760 text-medium-emphasis pa-6">Ebben a hónapban még nincs műszakod.</v-card>
    <v-card tag="section" v-else class="mw-760 overflow-x-auto pa-6">
      <v-table density="comfortable">
        <thead><tr class="text-medium-emphasis"><th class="py-2">Be</th><th>Ki</th><th>Szünet</th><th>Ledolgozott</th></tr></thead>
        <tbody>
          <tr v-for="e in svcItems" :key="e.id" class="border-t bc-soft">
            <td class="py-2">{{ stamp(e.clock_in_at) }}</td>
            <td>{{ stamp(e.clock_out_at) }}</td>
            <td>{{ e.break_minutes }} p</td>
            <td>{{ hours(e.worked_minutes) }}</td>
          </tr>
        </tbody>
      </v-table>
      <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="bejegyzés" @change="svcPage = $event" />
    </v-card>
  </template>
  <LoadingSpinner v-else />
</template>
