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
  <div class="overflow-hidden rounded-2xl border border-line-soft bg-white">
    <div class="grid grid-cols-7 border-b border-line-soft bg-surface-2 text-center text-xs font-bold uppercase tracking-wide text-muted">
      <div v-for="d in DAY_SHORT" :key="d" class="py-2">{{ d }}</div>
    </div>
    <div class="grid grid-cols-7">
      <div
        v-for="date in days"
        :key="date.toISOString()"
        class="min-h-[108px] cursor-pointer border-b border-r border-line-soft p-1.5 [&:nth-child(7n)]:border-r-0"
        :class="[info(date).other ? 'bg-surface-2/40' : '', info(date).closure ? 'bg-surface-2' : '']"
        @click="emit('create', info(date).iso)"
      >
        <div class="mb-1 flex items-center justify-between">
          <span
            class="grid size-6 place-items-center rounded-full text-[13px] font-semibold"
            :class="info(date).iso === today ? 'bg-brand text-white' : info(date).other ? 'text-muted' : ''"
          >
            {{ date.getDate() }}
          </span>
          <span v-if="info(date).closure" class="truncate text-[11px] font-semibold text-muted" :title="info(date).closure?.reason">Zárva</span>
        </div>
        <p v-if="info(date).leaves.length" class="mb-1 truncate text-[11px] font-semibold text-warn" :title="info(date).leaves.map((l) => l.staff?.name).join(', ')">
          {{ info(date).leaves.length }} fő távol
        </p>
        <button
          v-for="a in info(date).events.slice(0, MAX_VISIBLE)"
          :key="a.id"
          type="button"
          class="mb-0.5 block w-full cursor-pointer truncate rounded-md border-0 border-l-4 px-1.5 py-0.5 text-left text-[11px] font-semibold text-ink"
          :class="eventClass(a.status)"
          :style="{ background: a.color + '22', borderLeftColor: a.color }"
          :title="a.title"
          @click.stop="emit('open', a.id)"
        >
          {{ timeOf(a.start) }} {{ a.customer_name }}
        </button>
        <span v-if="info(date).events.length > MAX_VISIBLE" class="text-[11px] font-semibold text-muted">+{{ info(date).events.length - MAX_VISIBLE }} további</span>
      </div>
    </div>
  </div>
</template>
