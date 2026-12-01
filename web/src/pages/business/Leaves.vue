<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import type { Leave, LeaveRequest, Staff } from '@/types/offering'
import { Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const business = useBusinessStore()

const leaves = ref<Leave[]>([])
const requests = ref<LeaveRequest[]>([])
const staff = ref<Staff[]>([])
const loading = ref(true)
const notice = ref('')
const today = new Date().toISOString().slice(0, 10)

const form = useForm({ staff_id: '' as number | '', date_from: today, date_to: today, reason: '', cancel_affected: false })
const people = computed(() => staff.value.filter((s) => s.kind === 'person'))
const team = computed(() => !business.current?.is_solo)

async function load() {
  ;[leaves.value, requests.value, staff.value] = await Promise.all([
    api<Leave[]>(`/businesses/${businessId}/leaves`),
    api<LeaveRequest[]>(`/businesses/${businessId}/leave-requests`),
    api<Staff[]>(`/businesses/${businessId}/staff`),
  ])
  loading.value = false
}
onMounted(load)

async function add() {
  notice.value = ''
  const v = form.values
  const ok = await form.submit(async () => {
    const res = await api<{ affected_appointments: number; cancelled_appointments: number }>(`/businesses/${businessId}/leaves`, {
      method: 'POST',
      json: { staff_id: v.staff_id === '' ? null : v.staff_id, date_from: v.date_from, date_to: v.date_to, reason: v.reason || null, cancel_affected: v.cancel_affected },
    })
    if (res.affected_appointments > 0) {
      notice.value = res.cancelled_appointments > 0
        ? `${res.cancelled_appointments} foglalás lemondva az időszakban.`
        : `Figyelem: ${res.affected_appointments} élő foglalás esik az időszakra – ezeket neked kell áthelyezned vagy lemondanod.`
    }
  })
  if (ok) {
    form.values.reason = ''
    await load()
  }
}

async function remove(leave: Leave) {
  if (!window.confirm('Biztosan törlöd ezt a szabadságot?')) return
  await api(`/businesses/${businessId}/leaves/${leave.id}`, { method: 'DELETE' })
  await load()
}

async function approve(r: LeaveRequest) {
  await api(`/businesses/${businessId}/leave-requests/${r.id}/approve`, { method: 'POST' })
  await load()
}

async function reject(r: LeaveRequest) {
  const note = window.prompt('Indoklás az elutasításhoz (opcionális):') ?? undefined
  await api(`/businesses/${businessId}/leave-requests/${r.id}/reject`, { method: 'POST', json: { response_note: note || null } })
  await load()
}

const range = (from: string, to: string) => (from === to ? from : `${from} – ${to}`)
</script>

<template>
  <PageHeader title="Szabadságok" subtitle="Zárva tartás és szabadságok – ezekre az időszakokra nem lehet foglalni." />

  <v-card tag="section" v-if="requests.length" class="mb-5 mw-760 pa-6">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Szabadság-igénylések</h2>
    <ul class="ma-0 list-none pa-0">
      <li v-for="r in requests" :key="r.id" class="d-flex flex-wrap align-center justify-space-between ga-3 border-b bc-soft py-3 last-nb">
        <div>
          <b>{{ r.staff?.name }}</b> · {{ range(r.date_from, r.date_to) }}
          <div v-if="r.reason" class="text-body-medium text-medium-emphasis">{{ r.reason }}</div>
        </div>
        <div class="d-flex ga-2">
          <v-btn color="primary" size="small" type="button" @click="approve(r)" class="text-body-medium">Jóváhagy</v-btn>
          <v-btn variant="outlined" size="small" type="button" @click="reject(r)" class="text-body-medium">Elutasít</v-btn>
        </div>
      </li>
    </ul>
  </v-card>

  <v-card tag="form" novalidate @submit.prevent="add" class="mb-5 mw-760 pa-6">
    <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Új szabadság / zárva tartás</h2>
    <FormMessage :text="notice" tone="ok" />
    <FormMessage :text="form.message.value" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-select label="Ki?" :error-messages="form.error('staff_id')" id="staff" :items="[{ name: 'Az egész vállalkozás zárva', id: '' }, ...people]" item-title="name" item-value="id" v-model="form.values.staff_id" v-if="team" />
      <v-text-field label="Megjegyzés" :error-messages="form.error('reason')" id="reason" v-model="form.values.reason" placeholder="pl. Nyári szabadság" />
      <v-text-field type="date" label="Kezdete" :error-messages="form.error('date_from')" id="from" v-model="form.values.date_from" :min="today" />
      <v-text-field type="date" label="Vége" :error-messages="form.error('date_to')" id="to" v-model="form.values.date_to" :min="form.values.date_from" />
    </div>
    <v-checkbox v-model="form.values.cancel_affected" class="mb-5"><template #label><span>Az érintett foglalások automatikus lemondása <span class="text-medium-emphasis">(ha nincs bejelölve, a foglalásokról te döntesz)</span></span></template></v-checkbox>
    <v-btn color="primary" type="submit" :disabled="form.busy.value">Hozzáadás</v-btn>
  </v-card>

  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="leaves.length === 0" class="mw-760 text-medium-emphasis pa-6">Nincs rögzített szabadság.</v-card>
  <ul v-else class="ma-0 d-grid mw-760 list-none ga-3 pa-0">
    <v-card tag="li" v-for="l in leaves" :key="l.id" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
      <div>
        <b>{{ range(l.date_from, l.date_to) }}</b> · {{ l.staff?.name ?? 'Az egész vállalkozás' }}
        <div class="text-body-medium text-medium-emphasis">
          {{ l.reason ?? 'Szabadság' }}
          <span v-if="l.affected_appointments_count" class="font-weight-medium text-warning"> · {{ l.affected_appointments_count }} élő foglalás érintett</span>
        </div>
      </div>
      <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(l)" class="d-inline-flex align-center ga-1"><Trash2 :size="16" /> Törlés</v-btn>
    </v-card>
  </ul>
</template>
