<script setup lang="ts">
import { dayIndex } from '@/lib/calendar'
import { dayLabel, parseISO, timeOf } from '@/lib/dates'
import { STATUS_LABEL, type CalendarData } from '@/types/booking'
import { computed } from 'vue'

const props = defineProps<{ data: CalendarData }>()
const emit = defineEmits<{ open: [id: number] }>()

const index = computed(() => dayIndex(props.data))
const days = computed(() => [...new Set(props.data.appointments.map((a) => a.start.slice(0, 10)))].sort())
</script>

<template>
  <v-card tag="p" v-if="days.length === 0" class="text-medium-emphasis pa-6">Ebben az időszakban nincs foglalás.</v-card>
  <div v-else class="d-grid ga-4">
    <v-card tag="section" v-for="day in days" :key="day" class="pa-4">
      <h2 class="mb-2 mt-0 font-display text-title-medium font-weight-bold">{{ dayLabel(parseISO(day)) }}</h2>
      <ul class="ma-0 list-none pa-0">
        <li v-for="a in index.appointmentsOn(day)" :key="a.id">
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="emit('open', a.id)" class="d-flex w-100 align-center ga-3 rounded-lg px-2 py-3">
            <span class="w-24 flex-shrink-0 font-weight-medium">{{ timeOf(a.start) }}–{{ timeOf(a.end) }}</span>
            <span class="sz-12 flex-shrink-0 rounded-pill" :style="{ background: a.color }" />
            <span class="min-w-0 flex-grow-1 text-truncate" :class="{ 'text-decoration-line-through op-50': a.status === 'cancelled' || a.status === 'no_show' }">{{ a.title }}</span>
            <span class="flex-shrink-0 text-body-small font-weight-medium text-medium-emphasis">{{ STATUS_LABEL[a.status] }}</span>
          </v-btn>
        </li>
      </ul>
    </v-card>
  </div>
</template>
