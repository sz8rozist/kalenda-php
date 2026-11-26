<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { DAY_NAMES, WEEK_ORDER, type StaffBreak, type StaffBreaks } from '@/types/offering'
import { Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const business = useBusinessStore()

const groups = ref<StaffBreaks[]>([])
const loading = ref(true)
const form = useForm({ staff_id: '' as number | '', day_of_week: 1, start_at: '12:00', end_at: '12:30', label: '' })
const team = computed(() => !business.current?.is_solo)

async function load() {
  groups.value = await api<StaffBreaks[]>(`/businesses/${businessId}/breaks`)
  if (form.values.staff_id === '' && groups.value[0]) form.values.staff_id = groups.value[0].staff.id
  loading.value = false
}
onMounted(load)

async function add() {
  const v = form.values
  const ok = await form.submit(async () => {
    await api(`/businesses/${businessId}/breaks`, {
      method: 'POST',
      json: { staff_id: team.value && v.staff_id !== '' ? v.staff_id : null, day_of_week: v.day_of_week, start_at: v.start_at, end_at: v.end_at, label: v.label || null },
    })
  })
  if (ok) {
    form.values.label = ''
    await load()
  }
}

async function remove(b: StaffBreak) {
  await api(`/businesses/${businessId}/breaks/${b.id}`, { method: 'DELETE' })
  await load()
}
</script>

<template>
  <PageHeader title="Szünetek" subtitle="Visszatérő heti szünetek (pl. ebédszünet), amikor nem lehet foglalni." />

  <form class="card mb-5 max-w-[760px]" novalidate @submit.prevent="add">
    <h2 class="mb-4 mt-0 font-display text-xl font-bold">Új szünet</h2>
    <FormMessage :text="form.message.value" />
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField v-if="team" label="Munkatárs" for="staff" :error="form.error('staff_id')">
        <select id="staff" v-model="form.values.staff_id" class="input"><option v-for="g in groups" :key="g.staff.id" :value="g.staff.id">{{ g.staff.name }}</option></select>
      </FormField>
      <FormField label="Nap" for="day" :error="form.error('day_of_week')">
        <select id="day" v-model.number="form.values.day_of_week" class="input"><option v-for="d in WEEK_ORDER" :key="d" :value="d">{{ DAY_NAMES[d] }}</option></select>
      </FormField>
      <FormField label="Kezdete" for="start" :error="form.error('start_at')"><input id="start" v-model="form.values.start_at" class="input" type="time" /></FormField>
      <FormField label="Vége" for="end" :error="form.error('end_at')"><input id="end" v-model="form.values.end_at" class="input" type="time" /></FormField>
      <FormField label="Megnevezés" for="label" :error="form.error('label')" hint="alapértelmezés: Szünet"><input id="label" v-model="form.values.label" class="input" placeholder="pl. Ebédszünet" /></FormField>
    </div>
    <button type="submit" class="btn-primary" :disabled="form.busy.value">Hozzáadás</button>
  </form>

  <LoadingSpinner v-if="loading" />
  <div v-else class="grid max-w-[760px] gap-4">
    <section v-for="g in groups" :key="g.staff.id" class="card !p-4">
      <h2 v-if="team" class="mb-2 mt-0 font-display text-lg font-bold">{{ g.staff.name }}</h2>
      <p v-if="g.breaks.length === 0" class="m-0 text-sm text-muted">Nincs szünet.</p>
      <ul v-else class="m-0 list-none p-0">
        <li v-for="b in g.breaks" :key="b.id" class="flex items-center justify-between border-b border-line-soft py-2 last:border-0">
          <span><b>{{ DAY_NAMES[b.day_of_week] }}</b> {{ b.start_at }} – {{ b.end_at }} · {{ b.label }}</span>
          <button type="button" class="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent font-semibold text-danger" @click="remove(b)"><Trash2 :size="16" /> Törlés</button>
        </li>
      </ul>
    </section>
  </div>
</template>
