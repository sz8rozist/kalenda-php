<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import PortalAppointmentCard from '@/components/staff/PortalAppointmentCard.vue'
import { api, ApiError } from '@/lib/api'
import { useStaffPortalStore } from '@/stores/staffPortal'
import type { PortalClockState } from '@/types/staffPortal'
import { computed, ref } from 'vue'

const portal = useStaffPortalStore()
const data = computed(() => portal.dashboard!)
const busy = ref(false)
const message = ref('')

const sinceLabel = computed(() => {
  const s = data.value.time_clock?.open_since
  return s ? `${s.slice(0, 10).replace(/-/g, '. ')}. ${s.slice(11, 16)}` : ''
})

async function clock(kind: 'clock-in' | 'clock-out') {
  busy.value = true
  message.value = ''
  try {
    const state = await api<PortalClockState>(`/staff-portal/timesheet/${kind}`, { method: 'POST', json: kind === 'clock-out' ? {} : undefined })
    portal.dashboard = { ...data.value, time_clock: state }
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    message.value = Object.values(e.errors)[0]?.[0] ?? e.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <PageHeader :title="`Szia, ${data.staff.name}!`" :subtitle="`${data.business.name} – ma ${data.today_count} foglalásod van.`" />

  <v-card tag="section" v-if="data.time_clock" class="mb-6 mw-760 pa-6">
    <h2 class="mb-1 mt-0 font-display text-title-large font-weight-bold">Munkaidő</h2>
    <FormMessage :text="message" />
    <div v-if="data.time_clock.open_since" class="d-flex flex-wrap align-center justify-space-between ga-3">
      <p class="ma-0">Be vagy csekkolva <b>{{ sinceLabel }}</b> óta.
        <span v-if="data.time_clock.is_stale" class="font-weight-medium text-warning">Lehet, hogy elfelejtettél kicsekkolni.</span>
      </p>
      <v-btn color="primary" type="button" :disabled="busy" @click="clock('clock-out')">Kicsekkolás</v-btn>
    </div>
    <div v-else class="d-flex flex-wrap align-center justify-space-between ga-3">
      <p class="ma-0 text-medium-emphasis">Nem vagy becsekkolva.</p>
      <v-btn color="primary" type="button" :disabled="busy" @click="clock('clock-in')">Becsekkolás</v-btn>
    </div>
  </v-card>

  <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Következő foglalásaid</h2>
  <v-card tag="p" v-if="data.upcoming.length === 0" class="mw-760 text-medium-emphasis pa-6">Nincs közelgő foglalásod.</v-card>
  <div v-else class="d-grid mw-760 ga-3">
    <PortalAppointmentCard
      v-for="(a, i) in data.upcoming"
      :key="a.id"
      :appointment="{ ...a, can_manage: true }"
      @changed="(x) => (portal.dashboard!.upcoming[i] = x)"
    />
  </div>
</template>
