<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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

  <form class="card mb-5 max-w-[760px]" novalidate @submit.prevent="send">
    <h2 class="mb-4 mt-0 font-display text-xl font-bold">Új igénylés</h2>
    <FormMessage v-if="sent" text="Az igénylést elküldtük a vállalkozónak." tone="ok" />
    <FormMessage :text="form.message.value" />
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField label="Kezdete" for="from" :error="form.error('date_from')"><input id="from" v-model="form.values.date_from" class="input" type="date" :min="today" /></FormField>
      <FormField label="Vége" for="to" :error="form.error('date_to')"><input id="to" v-model="form.values.date_to" class="input" type="date" :min="form.values.date_from" /></FormField>
    </div>
    <FormField label="Megjegyzés" for="reason" :error="form.error('reason')"><input id="reason" v-model="form.values.reason" class="input" placeholder="pl. Családi esemény" /></FormField>
    <button type="submit" class="btn-primary" :disabled="form.busy.value">Igénylés elküldése</button>
  </form>

  <LoadingSpinner v-if="loading" />
  <p v-else-if="requests.length === 0" class="card max-w-[760px] text-muted">Még nincs igénylésed.</p>
  <section v-else class="card max-w-[760px]">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Igényléseid</h2>
    <ul class="m-0 list-none p-0">
      <li v-for="r in requests" :key="r.id" class="flex flex-wrap items-center justify-between gap-3 border-b border-line-soft py-3 last:border-0">
        <div>
          <b>{{ range(r.date_from, r.date_to) }}</b> · {{ LEAVE_STATUS_LABEL[r.status] }}
          <div v-if="r.reason" class="text-sm text-muted">{{ r.reason }}</div>
          <div v-if="r.response_note" class="text-sm text-muted">Válasz: {{ r.response_note }}</div>
        </div>
        <button v-if="r.status === 'pending'" type="button" class="btn-ghost !h-9 !px-4 !text-sm" @click="cancel(r)">Visszavonás</button>
      </li>
    </ul>
  </section>
</template>
