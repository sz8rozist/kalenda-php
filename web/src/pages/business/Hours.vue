<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { BusinessHour } from '@/types/business'
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId

/** Megjelenítési sorrend: hétfőtől vasárnapig (az API-ban 0 = vasárnap). */
const ORDER = [1, 2, 3, 4, 5, 6, 0]
const DAY_NAMES = ['Vasárnap', 'Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat']

interface Row {
  day_of_week: number
  is_closed: boolean
  open_at: string
  close_at: string
}

const rows = reactive<Row[]>([])
const loading = ref(true)
const saved = ref(false)
const form = useForm({})

function apply(hours: BusinessHour[]) {
  rows.splice(0, rows.length)
  for (const day of ORDER) {
    const h = hours.find((x) => x.day_of_week === day)
    rows.push({ day_of_week: day, is_closed: h?.is_closed ?? true, open_at: h?.open_at ?? '09:00', close_at: h?.close_at ?? '17:00' })
  }
}

onMounted(async () => {
  apply(await api<BusinessHour[]>(`/businesses/${businessId}/hours`))
  loading.value = false
})

async function save() {
  saved.value = false
  const ok = await form.submit(async () => {
    const hours = await api<BusinessHour[]>(`/businesses/${businessId}/hours`, {
      method: 'PUT',
      json: { hours: rows.map((r) => ({ day_of_week: r.day_of_week, is_closed: r.is_closed, open_at: r.is_closed ? null : r.open_at, close_at: r.is_closed ? null : r.close_at })) },
    })
    apply(hours)
  })
  saved.value = ok
}
</script>

<template>
  <h1 class="m-0 font-display text-[28px] font-extrabold">Nyitvatartás</h1>
  <p class="mb-5 mt-1 text-muted">A heti nyitvatartás. A konkrét szabadságok és zárva tartások a Szabadságok oldalon vannak.</p>

  <form class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A nyitvatartás mentve." />
    <FormMessage :text="form.message.value" />

    <LoadingSpinner v-if="loading" />
    <ul v-else class="m-0 mb-5 list-none p-0">
      <li v-for="(row, i) in rows" :key="row.day_of_week" class="border-b border-line-soft py-3 last:border-0">
        <div class="flex flex-wrap items-center gap-3">
          <span class="w-28 font-semibold">{{ DAY_NAMES[row.day_of_week] }}</span>
          <label class="flex items-center gap-2 text-sm">
            <input v-model="row.is_closed" type="checkbox" class="size-[18px] accent-brand" /> Zárva
          </label>
          <template v-if="!row.is_closed">
            <input v-model="row.open_at" class="input !h-10 !w-28" type="time" :aria-label="`${DAY_NAMES[row.day_of_week]} nyitás`" />
            <span class="text-muted">–</span>
            <input v-model="row.close_at" class="input !h-10 !w-28" type="time" :aria-label="`${DAY_NAMES[row.day_of_week]} zárás`" />
          </template>
        </div>
        <p v-if="form.error(`hours.${i}.close_at`) || form.error(`hours.${i}.day_of_week`)" class="mt-1 text-[13px] font-semibold text-danger" role="alert">
          {{ form.error(`hours.${i}.close_at`) ?? form.error(`hours.${i}.day_of_week`) }}
        </p>
      </li>
    </ul>

    <button type="submit" class="btn-primary" :disabled="form.busy.value || loading">Nyitvatartás mentése</button>
  </form>
</template>
