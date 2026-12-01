<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { dateOf, timeOf } from '@/lib/dates'
import { STATUS_LABEL, type GroupSession } from '@/types/booking'
import { formatHuf } from '@/types/offering'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId
const sessionId = route.params.sessionId
const path = `/businesses/${businessId}/group-sessions/${sessionId}`

const session = ref<GroupSession | null>(null)
const message = ref('')
const error = ref('')

const edit = useForm({ capacity: 10, price_huf: null as number | null, notes: '', date: '', time: '' })
const add = useForm({ customer_name: '', customer_email: '', customer_phone: '', notes: '', notify_customer: true })

const cancelled = computed(() => session.value?.status === 'cancelled')
const active = computed(() => (session.value?.attendees ?? []).filter((a) => a.status === 'pending' || a.status === 'confirmed'))
const hasAttendees = computed(() => active.value.length > 0)

function apply(s: GroupSession) {
  session.value = s
  Object.assign(edit.values, { capacity: s.capacity, price_huf: s.price_huf, notes: s.notes ?? '', date: dateOf(s.starts_at), time: timeOf(s.starts_at) })
}

onMounted(async () => apply(await api<GroupSession>(path)))

async function saveEdit() {
  message.value = ''
  const v = edit.values
  const ok = await edit.submit(async () => {
    apply(await api<GroupSession>(path, { method: 'PUT', json: { capacity: v.capacity, price_huf: v.price_huf, notes: v.notes || null, date: v.date, time: v.time } }))
  })
  if (ok) message.value = 'Az alkalom mentve.'
}

async function addAttendee() {
  message.value = ''
  const v = add.values
  const ok = await add.submit(async () => {
    await api(`${path}/attendees`, {
      method: 'POST',
      json: { customer_name: v.customer_name, customer_email: v.customer_email || null, customer_phone: v.customer_phone || null, notes: v.notes || null, notify_customer: v.notify_customer },
    })
    apply(await api<GroupSession>(path))
    Object.assign(add.values, { customer_name: '', customer_email: '', customer_phone: '', notes: '' })
  })
  if (ok) message.value = 'Jelentkező hozzáadva.'
}

async function cancelSession() {
  const n = active.value.length
  if (!window.confirm(`Lemondod az alkalmat?${n ? ` ${n} jelentkező foglalása is lemondásra kerül, és e-mailt kapnak.` : ''}`)) return
  error.value = ''
  try {
    await api(`${path}/cancel`, { method: 'POST' })
    await router.push(`/business/${businessId}/group-sessions`)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}
</script>

<template>
  <PageHeader :title="session?.service?.name ?? 'Alkalom'" :subtitle="session ? `${dateOf(session.starts_at)} ${timeOf(session.starts_at)}–${timeOf(session.ends_at)} · ${session.staff?.name ?? ''}` : ''">
    <template #actions>
      <v-btn variant="outlined" :to="`/business/${businessId}/group-sessions`">← Alkalmak</v-btn>
      <v-btn variant="outlined" color="error" v-if="session && !cancelled" type="button" @click="cancelSession">Alkalom lemondása</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!session" />
  <template v-else>
    <p v-if="cancelled" class="mb-4 rounded-lg bg-danger-soft px-4 py-3 text-body-medium font-weight-medium text-error">Ez az alkalom lemondva.</p>

    <div class="d-grid align-start ga-5 cols-lg-2">
      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Jelentkezők ({{ session.booked }} / {{ session.capacity }})</h2>
        <p v-if="!session.attendees?.length" class="text-body-medium text-medium-emphasis">Még nincs jelentkező.</p>
        <ul v-else class="ma-0 list-none pa-0">
          <li v-for="a in session.attendees" :key="a.appointment_id" class="d-flex align-center justify-space-between ga-3 border-b bc-soft py-3 last-nb">
            <div class="text-body-medium">
              <RouterLink :to="`/business/${businessId}/appointments/${a.appointment_id}`" class="font-weight-medium text-primary text-decoration-none">{{ a.customer_name }}</RouterLink>
              <div class="text-medium-emphasis">{{ [a.customer_email, a.customer_phone].filter(Boolean).join(' · ') }}</div>
            </div>
            <span class="flex-shrink-0 rounded-pill bg-surface-variant px-3 py-1 text-body-small font-weight-medium">{{ STATUS_LABEL[a.status] }}</span>
          </li>
        </ul>

        <form v-if="!cancelled" class="mt-5 border-t bc-soft pt-4" novalidate @submit.prevent="addAttendee">
          <h3 class="mb-3 mt-0 font-display text-body-large font-weight-bold">Jelentkező felvétele</h3>
          <FormMessage :text="add.message.value" />
          <v-text-field label="Név" :error-messages="add.error('customer_name')" id="aname" v-model="add.values.customer_name" />
          <div class="d-grid ga-4 cols-sm-2">
            <v-text-field type="email" label="E-mail" :error-messages="add.error('customer_email')" id="amail" v-model="add.values.customer_email" />
            <v-text-field type="tel" label="Telefon" :error-messages="add.error('customer_phone')" id="aphone" v-model="add.values.customer_phone" />
          </div>
          <v-checkbox v-model="add.values.notify_customer" label="Értesítő e-mail küldése" class="mb-4" />
          <v-btn color="primary" type="submit" :disabled="add.busy.value || session.places_left === 0">{{ session.places_left === 0 ? 'Betelt' : 'Hozzáadás' }}</v-btn>
        </form>
      </v-card>

      <v-card tag="form" v-if="!cancelled" novalidate @submit.prevent="saveEdit" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Alkalom adatai</h2>
        <FormMessage :text="edit.message.value" />
        <div class="d-grid ga-4 cols-sm-2">
          <v-text-field type="date" label="Nap" :error-messages="edit.error('date')" :hint="hasAttendees ? 'Jelentkezőkkel nem módosítható.' : undefined" persistent-hint id="edate" v-model="edit.values.date" :disabled="hasAttendees" />
          <v-text-field type="time" label="Kezdés" :error-messages="edit.error('time')" id="etime" v-model="edit.values.time" step="300" :disabled="hasAttendees" />
          <v-text-field type="number" label="Létszám (fő)" :error-messages="edit.error('capacity')" id="ecap" v-model.number="edit.values.capacity" min="1" max="500" />
          <v-text-field type="number" label="Ár / fő (Ft)" :error-messages="edit.error('price_huf')" :hint="formatHuf(session.price_huf)" persistent-hint id="eprice" v-model.number="edit.values.price_huf" min="0" step="500" />
        </div>
        <v-textarea label="Megjegyzés a jelentkezőknek" :error-messages="edit.error('notes')" id="enotes" v-model="edit.values.notes" class="h-24 py-3" />
        <v-btn color="primary" type="submit" :disabled="edit.busy.value">Mentés</v-btn>
      </v-card>
    </div>
  </template>
</template>
