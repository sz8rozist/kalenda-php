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
  <p v-if="days.length === 0" class="card text-muted">Ebben az időszakban nincs foglalás.</p>
  <div v-else class="grid gap-4">
    <section v-for="day in days" :key="day" class="card !p-4">
      <h2 class="mb-2 mt-0 font-display text-lg font-bold">{{ dayLabel(parseISO(day)) }}</h2>
      <ul class="m-0 list-none p-0">
        <li v-for="a in index.appointmentsOn(day)" :key="a.id">
          <button type="button" class="flex w-full cursor-pointer items-center gap-3 rounded-xl border-0 bg-transparent px-2 py-2.5 text-left hover:bg-surface-2" @click="emit('open', a.id)">
            <span class="w-24 shrink-0 font-semibold">{{ timeOf(a.start) }}–{{ timeOf(a.end) }}</span>
            <span class="size-3 shrink-0 rounded-full" :style="{ background: a.color }" />
            <span class="min-w-0 flex-1 truncate" :class="{ 'line-through opacity-50': a.status === 'cancelled' || a.status === 'no_show' }">{{ a.title }}</span>
            <span class="shrink-0 text-xs font-semibold text-muted">{{ STATUS_LABEL[a.status] }}</span>
          </button>
        </li>
      </ul>
    </section>
  </div>
</template>
