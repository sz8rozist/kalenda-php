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
    <template #actions><RouterLink :to="`/business/${businessId}/staff`" class="btn-ghost no-underline">← Munkatársak</RouterLink></template>
  </PageHeader>

  <form class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A munkaidő mentve." />
    <FormMessage :text="form.message.value" />

    <LoadingSpinner v-if="loading" />
    <ul v-else class="m-0 mb-5 list-none p-0">
      <li v-for="(row, i) in rows" :key="row.day_of_week" class="border-b border-line-soft py-3 last:border-0">
        <div class="flex flex-wrap items-center gap-3">
          <span class="w-28 font-semibold">{{ DAY_NAMES[row.day_of_week] }}</span>
          <label class="flex items-center gap-2 text-sm"><input v-model="row.is_day_off" type="checkbox" class="size-[18px] accent-brand" /> Szabadnap</label>
          <template v-if="!row.is_day_off">
            <input v-model="row.start_at" class="input !h-10 !w-28" type="time" :aria-label="`${DAY_NAMES[row.day_of_week]} kezdés`" />
            <span class="text-muted">–</span>
            <input v-model="row.end_at" class="input !h-10 !w-28" type="time" :aria-label="`${DAY_NAMES[row.day_of_week]} befejezés`" />
          </template>
        </div>
        <p v-if="form.error(`hours.${i}.end_at`) || form.error(`hours.${i}.day_of_week`)" class="mt-1 text-[13px] font-semibold text-danger" role="alert">
          {{ form.error(`hours.${i}.end_at`) ?? form.error(`hours.${i}.day_of_week`) }}
        </p>
      </li>
    </ul>
    <button type="submit" class="btn-primary" :disabled="form.busy.value || loading">Munkaidő mentése</button>
  </form>
</template>
