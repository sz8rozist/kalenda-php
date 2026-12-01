<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { LEAVE_STATUS_LABEL, type PortalLeaveRequest } from '@/types/staffPortal'
import { onMounted, ref } from 'vue'

const requests = ref<PortalLeaveRequest[]>([])
const loading = ref(true)
const sent = ref(false)
const today = new Date().toISOString().slice(0, 10)
const form = useForm({ date_from: today, date_to: today, reason: '' })

async function load() {
  requests.value = await api<PortalLeaveRequest[]>('/staff-portal/leave-requests')
  loading.value = false
}
onMounted(load)

async function send() {
  sent.value = false
  const v = form.values
  const ok = await form.submit(async () => {
    await api('/staff-portal/leave-requests', { method: 'POST', json: { date_from: v.date_from, date_to: v.date_to, reason: v.reason || null } })
  })
  if (ok) {
    sent.value = true
    form.values.reason = ''
    await load()
  }
}

async function cancel(r: PortalLeaveRequest) {
  if (!window.confirm('Visszavonod ezt az igénylést?')) return
  await api(`/staff-portal/leave-requests/${r.id}/cancel`, { method: 'POST' })
  await load()
}

const range = (from: string, to: string) => (from === to ? from : `${from} – ${to}`)
</script>

<template>
  <PageHeader title="Szabadság" subtitle="Szabadság-igénylés – a vállalkozó jóváhagyása után kerül be a naptárba." />

  <v-card tag="form" novalidate @submit.prevent="send" class="mb-5 mw-760 pa-6">
    <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Új igénylés</h2>
    <FormMessage v-if="sent" text="Az igénylést elküldtük a vállalkozónak." tone="ok" />
    <FormMessage :text="form.message.value" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-text-field type="date" label="Kezdete" :error-messages="form.error('date_from')" id="from" v-model="form.values.date_from" :min="today" />
      <v-text-field type="date" label="Vége" :error-messages="form.error('date_to')" id="to" v-model="form.values.date_to" :min="form.values.date_from" />
    </div>
    <v-text-field label="Megjegyzés" :error-messages="form.error('reason')" id="reason" v-model="form.values.reason" placeholder="pl. Családi esemény" />
    <v-btn color="primary" type="submit" :disabled="form.busy.value">Igénylés elküldése</v-btn>
  </v-card>

  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="requests.length === 0" class="mw-760 text-medium-emphasis pa-6">Még nincs igénylésed.</v-card>
  <v-card tag="section" v-else class="mw-760 pa-6">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Igényléseid</h2>
    <ul class="ma-0 list-none pa-0">
      <li v-for="r in requests" :key="r.id" class="d-flex flex-wrap align-center justify-space-between ga-3 border-b bc-soft py-3 last-nb">
        <div>
          <b>{{ range(r.date_from, r.date_to) }}</b> · {{ LEAVE_STATUS_LABEL[r.status] }}
          <div v-if="r.reason" class="text-body-medium text-medium-emphasis">{{ r.reason }}</div>
          <div v-if="r.response_note" class="text-body-medium text-medium-emphasis">Válasz: {{ r.response_note }}</div>
        </div>
        <v-btn variant="outlined" size="small" v-if="r.status === 'pending'" type="button" @click="cancel(r)" class="text-body-medium">Visszavonás</v-btn>
      </li>
    </ul>
  </v-card>
</template>
