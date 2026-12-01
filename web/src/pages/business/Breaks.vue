<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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

  <v-card tag="form" novalidate @submit.prevent="add" class="mb-5 mw-760 pa-6">
    <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Új szünet</h2>
    <FormMessage :text="form.message.value" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-select label="Munkatárs" :error-messages="form.error('staff_id')" id="staff" :items="groups" item-title="staff.name" item-value="staff.id" v-model="form.values.staff_id" v-if="team" />
      <v-select label="Nap" :error-messages="form.error('day_of_week')" id="day" :items="WEEK_ORDER.map((d) => ({ title: `${DAY_NAMES[d]}`, value: d }))" v-model.number="form.values.day_of_week" />
      <v-text-field type="time" label="Kezdete" :error-messages="form.error('start_at')" id="start" v-model="form.values.start_at" />
      <v-text-field type="time" label="Vége" :error-messages="form.error('end_at')" id="end" v-model="form.values.end_at" />
      <v-text-field label="Megnevezés" :error-messages="form.error('label')" hint="alapértelmezés: Szünet" persistent-hint id="label" v-model="form.values.label" placeholder="pl. Ebédszünet" />
    </div>
    <v-btn color="primary" type="submit" :disabled="form.busy.value">Hozzáadás</v-btn>
  </v-card>

  <LoadingSpinner v-if="loading" />
  <div v-else class="d-grid mw-760 ga-4">
    <v-card tag="section" v-for="g in groups" :key="g.staff.id" class="pa-4">
      <h2 v-if="team" class="mb-2 mt-0 font-display text-title-medium font-weight-bold">{{ g.staff.name }}</h2>
      <p v-if="g.breaks.length === 0" class="ma-0 text-body-medium text-medium-emphasis">Nincs szünet.</p>
      <ul v-else class="ma-0 list-none pa-0">
        <li v-for="b in g.breaks" :key="b.id" class="d-flex align-center justify-space-between border-b bc-soft py-2 last-nb">
          <span><b>{{ DAY_NAMES[b.day_of_week] }}</b> {{ b.start_at }} – {{ b.end_at }} · {{ b.label }}</span>
          <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(b)" class="d-inline-flex align-center ga-1"><Trash2 :size="16" /> Törlés</v-btn>
        </li>
      </ul>
    </v-card>
  </div>
</template>
