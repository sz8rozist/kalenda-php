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
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Nyitvatartás</h1>
  <p class="mb-5 mt-1 text-medium-emphasis">A heti nyitvatartás. A konkrét szabadságok és zárva tartások a Szabadságok oldalon vannak.</p>

  <v-card tag="form" novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage v-if="saved" tone="ok" text="A nyitvatartás mentve." />
    <FormMessage :text="form.message.value" />

    <LoadingSpinner v-if="loading" />
    <ul v-else class="ma-0 mb-5 list-none pa-0">
      <li v-for="(row, i) in rows" :key="row.day_of_week" class="border-b bc-soft py-3 last-nb">
        <div class="d-flex flex-wrap align-center ga-3">
          <span class="w-28 font-weight-medium">{{ DAY_NAMES[row.day_of_week] }}</span>
          <v-checkbox v-model="row.is_closed" label="Zárva" />
          <template v-if="!row.is_closed">
            <v-text-field density="compact" hide-details type="time" v-model="row.open_at" :aria-label="`${DAY_NAMES[row.day_of_week]} nyitás`" class="h-10 w-28 mt-0" />
            <span class="text-medium-emphasis">–</span>
            <v-text-field density="compact" hide-details type="time" v-model="row.close_at" :aria-label="`${DAY_NAMES[row.day_of_week]} zárás`" class="h-10 w-28 mt-0" />
          </template>
        </div>
        <p v-if="form.error(`hours.${i}.close_at`) || form.error(`hours.${i}.day_of_week`)" class="mt-1 fs-13 font-weight-medium text-error" role="alert">
          {{ form.error(`hours.${i}.close_at`) ?? form.error(`hours.${i}.day_of_week`) }}
        </p>
      </li>
    </ul>

    <v-btn color="primary" type="submit" :disabled="form.busy.value || loading">Nyitvatartás mentése</v-btn>
  </v-card>
</template>
