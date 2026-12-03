<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { DAY_NAMES, WEEK_ORDER, type Staff, type StaffHour } from '@/types/offering'
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const staffId = route.params.staffId

interface Row {
  day_of_week: number
  is_day_off: boolean
  start_at: string
  end_at: string
}

const rows = reactive<Row[]>([])
const staffName = ref('')
const loading = ref(true)
const saved = ref(false)
const form = useForm({})

function apply(hours: StaffHour[]) {
  rows.splice(0, rows.length)
  for (const day of WEEK_ORDER) {
    const h = hours.find((x) => x.day_of_week === day)
    rows.push({ day_of_week: day, is_day_off: h?.is_day_off ?? true, start_at: h?.start_at ?? '09:00', end_at: h?.end_at ?? '17:00' })
  }
}

onMounted(async () => {
  const [staff, hours] = await Promise.all([api<Staff>(`/businesses/${businessId}/staff/${staffId}`), api<StaffHour[]>(`/businesses/${businessId}/staff/${staffId}/hours`)])
  staffName.value = staff.name
  apply(hours)
  loading.value = false
})

async function save() {
  saved.value = false
  const ok = await form.submit(async () => {
    apply(
      await api<StaffHour[]>(`/businesses/${businessId}/staff/${staffId}/hours`, {
        method: 'PUT',
        json: { hours: rows.map((r) => ({ day_of_week: r.day_of_week, is_day_off: r.is_day_off, start_at: r.is_day_off ? null : r.start_at, end_at: r.is_day_off ? null : r.end_at })) },
      }),
    )
  })
  saved.value = ok
}
</script>

<template>
  <PageHeader :title="`Munkaidő – ${staffName}`" subtitle="A heti munkaidő; ebből számolódnak a szabad időpontok.">
    <template #actions><v-btn variant="outlined" :to="`/business/${businessId}/staff`">← Munkatársak</v-btn></template>
  </PageHeader>

  <v-card tag="form" novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage v-if="saved" tone="ok" text="A munkaidő mentve." />
    <FormMessage :text="form.message.value" />

    <LoadingSpinner v-if="loading" />
    <ul v-else class="ma-0 mb-5 list-none pa-0">
      <li v-for="(row, i) in rows" :key="row.day_of_week" class="border-b bc-soft py-3 last-nb">
        <div class="d-flex flex-wrap align-center ga-3">
          <span class="w-28 font-weight-medium">{{ DAY_NAMES[row.day_of_week] }}</span>
          <v-checkbox v-model="row.is_day_off" label="Szabadnap" />
          <template v-if="!row.is_day_off">
            <v-text-field density="compact" hide-details type="time" v-model="row.start_at" :aria-label="`${DAY_NAMES[row.day_of_week]} kezdés`" class="h-10 w-28 mt-0" />
            <span class="text-medium-emphasis">–</span>
            <v-text-field density="compact" hide-details type="time" v-model="row.end_at" :aria-label="`${DAY_NAMES[row.day_of_week]} befejezés`" class="h-10 w-28 mt-0" />
          </template>
        </div>
        <p v-if="form.error(`hours.${i}.end_at`) || form.error(`hours.${i}.day_of_week`)" class="mt-1 fs-13 font-weight-medium text-error" role="alert">
          {{ form.error(`hours.${i}.end_at`) ?? form.error(`hours.${i}.day_of_week`) }}
        </p>
      </li>
    </ul>
    <v-btn color="primary" type="submit" :disabled="form.busy.value || loading">Munkaidő mentése</v-btn>
  </v-card>
</template>
