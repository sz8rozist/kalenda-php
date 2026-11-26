<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
      <RouterLink :to="`/business/${businessId}/group-sessions`" class="btn-ghost no-underline">← Alkalmak</RouterLink>
      <button v-if="session && !cancelled" type="button" class="btn-ghost !text-danger" @click="cancelSession">Alkalom lemondása</button>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!session" />
  <template v-else>
    <p v-if="cancelled" class="mb-4 rounded-xl bg-danger-soft px-4 py-3 text-sm font-semibold text-danger">Ez az alkalom lemondva.</p>

    <div class="grid items-start gap-5 lg:grid-cols-2">
      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Jelentkezők ({{ session.booked }} / {{ session.capacity }})</h2>
        <p v-if="!session.attendees?.length" class="text-sm text-muted">Még nincs jelentkező.</p>
        <ul v-else class="m-0 list-none p-0">
          <li v-for="a in session.attendees" :key="a.appointment_id" class="flex items-center justify-between gap-3 border-b border-line-soft py-2.5 last:border-0">
            <div class="text-sm">
              <RouterLink :to="`/business/${businessId}/appointments/${a.appointment_id}`" class="font-semibold text-brand no-underline">{{ a.customer_name }}</RouterLink>
              <div class="text-muted">{{ [a.customer_email, a.customer_phone].filter(Boolean).join(' · ') }}</div>
            </div>
            <span class="shrink-0 rounded-full bg-surface-2 px-2.5 py-0.5 text-xs font-semibold">{{ STATUS_LABEL[a.status] }}</span>
          </li>
        </ul>

        <form v-if="!cancelled" class="mt-5 border-t border-line-soft pt-4" novalidate @submit.prevent="addAttendee">
          <h3 class="mb-3 mt-0 font-display text-base font-bold">Jelentkező felvétele</h3>
          <FormMessage :text="add.message.value" />
          <FormField label="Név" for="aname" :error="add.error('customer_name')"><input id="aname" v-model="add.values.customer_name" class="input" /></FormField>
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField label="E-mail" for="amail" :error="add.error('customer_email')"><input id="amail" v-model="add.values.customer_email" class="input" type="email" /></FormField>
            <FormField label="Telefon" for="aphone" :error="add.error('customer_phone')"><input id="aphone" v-model="add.values.customer_phone" class="input" type="tel" /></FormField>
          </div>
          <label class="mb-4 flex items-center gap-2 text-sm"><input v-model="add.values.notify_customer" type="checkbox" class="size-[18px] accent-brand" /> Értesítő e-mail küldése</label>
          <button type="submit" class="btn-primary" :disabled="add.busy.value || session.places_left === 0">{{ session.places_left === 0 ? 'Betelt' : 'Hozzáadás' }}</button>
        </form>
      </section>

      <form v-if="!cancelled" class="card" novalidate @submit.prevent="saveEdit">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Alkalom adatai</h2>
        <FormMessage :text="edit.message.value" />
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField label="Nap" for="edate" :error="edit.error('date')" :hint="hasAttendees ? 'Jelentkezőkkel nem módosítható.' : undefined">
            <input id="edate" v-model="edit.values.date" class="input" type="date" :disabled="hasAttendees" />
          </FormField>
          <FormField label="Kezdés" for="etime" :error="edit.error('time')">
            <input id="etime" v-model="edit.values.time" class="input" type="time" step="300" :disabled="hasAttendees" />
          </FormField>
          <FormField label="Létszám (fő)" for="ecap" :error="edit.error('capacity')"><input id="ecap" v-model.number="edit.values.capacity" class="input" type="number" min="1" max="500" /></FormField>
          <FormField label="Ár / fő (Ft)" for="eprice" :error="edit.error('price_huf')" :hint="formatHuf(session.price_huf)">
            <input id="eprice" v-model.number="edit.values.price_huf" class="input" type="number" min="0" step="500" />
          </FormField>
        </div>
        <FormField label="Megjegyzés a jelentkezőknek" for="enotes" :error="edit.error('notes')"><textarea id="enotes" v-model="edit.values.notes" class="input !h-24 py-3" /></FormField>
        <button type="submit" class="btn-primary" :disabled="edit.busy.value">Mentés</button>
      </form>
    </div>
  </template>
</template>
