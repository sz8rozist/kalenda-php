<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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

  <section v-if="requests.length" class="card mb-5 max-w-[760px]">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Szabadság-igénylések</h2>
    <ul class="m-0 list-none p-0">
      <li v-for="r in requests" :key="r.id" class="flex flex-wrap items-center justify-between gap-3 border-b border-line-soft py-3 last:border-0">
        <div>
          <b>{{ r.staff?.name }}</b> · {{ range(r.date_from, r.date_to) }}
          <div v-if="r.reason" class="text-sm text-muted">{{ r.reason }}</div>
        </div>
        <div class="flex gap-2">
          <button type="button" class="btn-primary !h-9 !px-4 !text-sm" @click="approve(r)">Jóváhagy</button>
          <button type="button" class="btn-ghost !h-9 !px-4 !text-sm" @click="reject(r)">Elutasít</button>
        </div>
      </li>
    </ul>
  </section>

  <form class="card mb-5 max-w-[760px]" novalidate @submit.prevent="add">
    <h2 class="mb-4 mt-0 font-display text-xl font-bold">Új szabadság / zárva tartás</h2>
    <FormMessage :text="notice" tone="ok" />
    <FormMessage :text="form.message.value" />
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField v-if="team" label="Ki?" for="staff" :error="form.error('staff_id')">
        <select id="staff" v-model="form.values.staff_id" class="input">
          <option value="">Az egész vállalkozás zárva</option>
          <option v-for="s in people" :key="s.id" :value="s.id">{{ s.name }}</option>
        </select>
      </FormField>
      <FormField label="Megjegyzés" for="reason" :error="form.error('reason')"><input id="reason" v-model="form.values.reason" class="input" placeholder="pl. Nyári szabadság" /></FormField>
      <FormField label="Kezdete" for="from" :error="form.error('date_from')"><input id="from" v-model="form.values.date_from" class="input" type="date" :min="today" /></FormField>
      <FormField label="Vége" for="to" :error="form.error('date_to')"><input id="to" v-model="form.values.date_to" class="input" type="date" :min="form.values.date_from" /></FormField>
    </div>
    <label class="mb-5 flex items-start gap-2 text-sm">
      <input v-model="form.values.cancel_affected" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
      <span>Az érintett foglalások automatikus lemondása <span class="text-muted">(ha nincs bejelölve, a foglalásokról te döntesz)</span></span>
    </label>
    <button type="submit" class="btn-primary" :disabled="form.busy.value">Hozzáadás</button>
  </form>

  <LoadingSpinner v-if="loading" />
  <p v-else-if="leaves.length === 0" class="card max-w-[760px] text-muted">Nincs rögzített szabadság.</p>
  <ul v-else class="m-0 grid max-w-[760px] list-none gap-3 p-0">
    <li v-for="l in leaves" :key="l.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4">
      <div>
        <b>{{ range(l.date_from, l.date_to) }}</b> · {{ l.staff?.name ?? 'Az egész vállalkozás' }}
        <div class="text-sm text-muted">
          {{ l.reason ?? 'Szabadság' }}
          <span v-if="l.affected_appointments_count" class="font-semibold text-warn"> · {{ l.affected_appointments_count }} élő foglalás érintett</span>
        </div>
      </div>
      <button type="button" class="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent font-semibold text-danger" @click="remove(l)"><Trash2 :size="16" /> Törlés</button>
    </li>
  </ul>
</template>
