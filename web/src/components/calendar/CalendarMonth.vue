<script setup lang="ts">
import { dayIndex, eventClass } from '@/lib/calendar'
import { DAY_SHORT, monthGrid, timeOf, toISO } from '@/lib/dates'
import type { CalendarData } from '@/types/booking'
import { computed } from 'vue'

const props = defineProps<{ cursor: Date; data: CalendarData }>()
const emit = defineEmits<{ open: [id: number]; create: [date: string] }>()

const MAX_VISIBLE = 3
const days = computed(() => monthGrid(props.cursor))
const index = computed(() => dayIndex(props.data))
const today = toISO(new Date())

function info(date: Date) {
  const iso = toISO(date)
  const closure = index.value.closuresOn(iso)[0]
  const leaves = index.value.leavesOn(iso)
  return { iso, events: index.value.appointmentsOn(iso), closure, leaves, other: date.getMonth() !== props.cursor.getMonth() }
}
</script>

<template>
  <div class="overflow-hidden rounded-lg border bc-soft bg-white">
    <div class="d-grid cols-7 border-b bc-soft bg-surface-variant text-center text-body-small font-weight-bold text-uppercase text-medium-emphasis">
      <div v-for="d in DAY_SHORT" :key="d" class="py-2">{{ d }}</div>
    </div>
    <div class="d-grid cols-7">
      <div
        v-for="date in days"
        :key="date.toISOString()"
        class="h-108 cursor-pointer border-b border-r bc-soft pa-2 nth7-nb"
        :class="[info(date).other ? 'bg-s2-40' : '', info(date).closure ? 'bg-surface-variant' : '']"
        @click="emit('create', info(date).iso)"
      >
        <div class="mb-1 d-flex align-center justify-space-between">
          <span
            class="d-grid sz-24 pic rounded-pill fs-13 font-weight-medium"
            :class="info(date).iso === today ? 'bg-primary text-white' : info(date).other ? 'text-medium-emphasis' : ''"
          >
            {{ date.getDate() }}
          </span>
          <span v-if="info(date).closure" class="text-truncate fs-11 font-weight-medium text-medium-emphasis" :title="info(date).closure?.reason">Zárva</span>
        </div>
        <p v-if="info(date).leaves.length" class="mb-1 text-truncate fs-11 font-weight-medium text-warning" :title="info(date).leaves.map((l) => l.staff?.name).join(', ')">
          {{ info(date).leaves.length }} fő távol
        </p>
        <v-btn
          v-for="a in info(date).events.slice(0, MAX_VISIBLE)"
          :key="a.id"
          variant="flat"
          size="x-small"
          block
          rounded="sm"
          class="ev-btn mb-1 bl-4 fs-11"
          :class="eventClass(a.status)"
          :style="{ background: a.color + '22', borderLeftColor: a.color }"
          :title="a.title"
          @click.stop="emit('open', a.id)"
        >
          <span class="text-truncate">{{ timeOf(a.start) }} {{ a.customer_name }}</span>
        </v-btn>
        <span v-if="info(date).events.length > MAX_VISIBLE" class="fs-11 font-weight-medium text-medium-emphasis">+{{ info(date).events.length - MAX_VISIBLE }} további</span>
      </div>
    </div>
  </div>
</template>
