<script setup lang="ts">
import { dayIndex, eventClass } from '@/lib/calendar'
import { DAY_SHORT, minutesOf, timeOf, toISO, weekDays } from '@/lib/dates'
import type { CalendarData } from '@/types/booking'
import { computed } from 'vue'

const props = defineProps<{ cursor: Date; data: CalendarData }>()
const emit = defineEmits<{ open: [id: number]; create: [date: string] }>()

const FIRST_HOUR = 7
const LAST_HOUR = 21
const HOUR_PX = 56
const hours = Array.from({ length: LAST_HOUR - FIRST_HOUR }, (_, i) => FIRST_HOUR + i)
const days = computed(() => weekDays(props.cursor))
const index = computed(() => dayIndex(props.data))
const today = toISO(new Date())

function top(start: string): number {
  return Math.max(0, ((minutesOf(start) - FIRST_HOUR * 60) / 60) * HOUR_PX)
}

function height(start: string, end: string): number {
  return Math.max(22, ((minutesOf(end) - minutesOf(start)) / 60) * HOUR_PX - 2)
}
</script>

<template>
  <div class="overflow-x-auto rounded-2xl border border-line-soft bg-white">
    <div class="grid min-w-[760px] grid-cols-[56px_repeat(7,1fr)]">
      <div class="border-b border-line-soft bg-surface-2" />
      <div
        v-for="(date, i) in days"
        :key="date.toISOString()"
        class="border-b border-l border-line-soft bg-surface-2 py-2 text-center"
        :class="toISO(date) === today ? 'text-brand' : 'text-muted'"
      >
        <div class="text-xs font-bold uppercase">{{ DAY_SHORT[i] }}</div>
        <div class="text-lg font-extrabold" :class="toISO(date) === today ? 'text-brand' : 'text-ink'">{{ date.getDate() }}</div>
        <div class="min-h-4 text-[11px] font-semibold">
          <template v-if="index.closuresOn(toISO(date))[0]">Zárva</template>
          <template v-else-if="index.leavesOn(toISO(date)).length">{{ index.leavesOn(toISO(date)).length }} fő távol</template>
        </div>
      </div>

      <div class="relative" :style="{ height: hours.length * HOUR_PX + 'px' }">
        <div v-for="h in hours" :key="h" class="absolute right-2 -translate-y-2 text-[11px] text-muted" :style="{ top: (h - FIRST_HOUR) * HOUR_PX + 'px' }">
          {{ String(h).padStart(2, '0') }}:00
        </div>
      </div>
      <div
        v-for="date in days"
        :key="'col' + date.toISOString()"
        class="relative cursor-pointer border-l border-line-soft"
        :class="index.closuresOn(toISO(date))[0] ? 'bg-surface-2' : ''"
        :style="{ height: hours.length * HOUR_PX + 'px' }"
        @click="emit('create', toISO(date))"
      >
        <div v-for="h in hours" :key="h" class="absolute inset-x-0 border-t border-line-soft" :style="{ top: (h - FIRST_HOUR) * HOUR_PX + 'px' }" />
        <button
          v-for="a in index.appointmentsOn(toISO(date))"
          :key="a.id"
          type="button"
          class="absolute inset-x-0.5 cursor-pointer overflow-hidden rounded-md border-0 border-l-4 px-1.5 py-0.5 text-left text-[11px] font-semibold text-ink"
          :class="eventClass(a.status)"
          :style="{ top: top(a.start) + 'px', height: height(a.start, a.end) + 'px', background: a.color + '33', borderLeftColor: a.color }"
          :title="a.title"
          @click.stop="emit('open', a.id)"
        >
          {{ timeOf(a.start) }}–{{ timeOf(a.end) }}<br />{{ a.title }}
        </button>
      </div>
    </div>
  </div>
</template>
