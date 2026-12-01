<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PublicAppointmentCard from '@/components/PublicAppointmentCard.vue'
import { api, ApiError } from '@/lib/api'
import { toISO } from '@/lib/dates'
import { formatHuf } from '@/types/offering'
import type { PublicAppointment } from '@/types/public'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const token = route.params.token as string
// Beágyazott foglalás után a Stripe visszatérési címe tartalmazza a gazda-oldalt (?host=): csak http(s) eredetet fogadunk el
const backHost = (() => {
  try {
    const u = new URL(String(route.query.host ?? ''))
    return u.protocol === 'https:' || u.protocol === 'http:' ? u.origin : null
  } catch {
    return null
  }
})()

const appointment = ref<PublicAppointment | null>(null)
const error = ref('')
const notice = ref('')
const busy = ref(false)
const rescheduling = ref(false)
const date = ref(toISO(new Date()))
const time = ref('')
const slots = ref<string[]>([])

async function load() {
  try {
    // Visszatérés a Stripe Checkoutból: a szerver ellenőrzi a fizetést (a webhook a hiteles forrás, ez csak gyorsítás).
    const sessionId = route.query.session_id
    if (route.query.payment === 'success' && typeof sessionId === 'string') {
      const res = await api<{ appointment: PublicAppointment; paid: boolean }>(`/public/bookings/${token}/payment/confirm`, { method: 'POST', json: { session_id: sessionId } })
      appointment.value = res.appointment
      notice.value = res.paid ? 'Köszönjük, a fizetés megérkezett – a foglalásod rögzítve van.' : 'A fizetés feldolgozása folyamatban van – a visszaigazolást e-mailben küldjük.'
    } else if (route.query.payment === 'cancelled') {
      notice.value = 'A fizetés megszakadt. A foglalás csak az előleg megfizetésével érvényes – foglalj újra, ha szeretnéd.'
    }
    appointment.value = await api<PublicAppointment>(`/public/bookings/${token}`)
    date.value = appointment.value.starts_at.slice(0, 10) < toISO(new Date()) ? toISO(new Date()) : appointment.value.starts_at.slice(0, 10)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A foglalás nem található.'
  }
}
onMounted(load)

async function loadSlots() {
  time.value = ''
  slots.value = []
  if (!rescheduling.value) return
  try {
    slots.value = await api<string[]>(`/public/bookings/${token}/slots?date=${date.value}`)
  } catch {
    slots.value = []
  }
}
watch([date, rescheduling], loadSlots)

async function payNow() {
  busy.value = true
  error.value = ''
  try {
    const res = await api<{ checkout_url: string }>(`/public/bookings/${token}/payment/checkout`, { method: 'POST', json: { embed_host: backHost } })
    window.location.href = res.checkout_url
  } catch (e) {
    error.value = e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'A fizetés nem indítható el.'
    busy.value = false
  }
}

async function run(action: () => Promise<PublicAppointment>, success: string) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    appointment.value = await action()
    notice.value = success
    rescheduling.value = false
  } catch (e) {
    error.value = e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'A művelet nem sikerült.'
    if (e instanceof ApiError && e.errors.time) await loadSlots()
  } finally {
    busy.value = false
  }
}

const reschedule = () => run(() => api<PublicAppointment>(`/public/bookings/${token}`, { method: 'PATCH', json: { date: date.value, time: time.value } }), 'Az időpontodat áthelyeztük.')
const cancel = () =>
  window.confirm('Biztosan lemondod a foglalásodat?') ? run(() => api<PublicAppointment>(`/public/bookings/${token}/cancel`, { method: 'POST' }), 'A foglalásodat lemondtuk.') : undefined
</script>

<template>
  <h1 class="mb-5 mt-0 font-display fs-30 font-weight-bold">Foglalásod</h1>
  <FormMessage :text="error" />
  <FormMessage :text="notice" tone="ok" />
  <v-btn variant="outlined" v-if="backHost" :href="backHost" class="mb-5 d-inline-block">← Vissza az oldalra</v-btn>
  <LoadingSpinner v-if="!appointment && !error" />

  <template v-if="appointment">
    <PublicAppointmentCard :appointment="appointment" />

    <v-card tag="section" v-if="appointment.payment.status === 'pending' && (appointment.payment.amount_huf ?? 0) > 0 && ['pending', 'confirmed'].includes(appointment.status)" class="mt-5 d-flex flex-wrap align-center justify-space-between ga-3 pa-6">
      <div>
        <b>Az előleg még nincs kifizetve</b>
        <div class="text-body-medium text-medium-emphasis">A foglalás az előleg megfizetésével érvényes: {{ formatHuf(appointment.payment.amount_huf) }}.</div>
      </div>
      <v-btn color="primary" type="button" :disabled="busy" @click="payNow">Fizetés most</v-btn>
    </v-card>

    <v-card tag="section" v-if="appointment.can_modify || appointment.can_cancel" class="mt-5 pa-6">
      <div class="d-flex flex-wrap ga-3">
        <v-btn color="primary" v-if="appointment.can_modify" type="button" @click="rescheduling = !rescheduling">Időpont módosítása</v-btn>
        <v-btn variant="outlined" color="error" v-if="appointment.can_cancel" type="button" :disabled="busy" @click="cancel">Foglalás lemondása</v-btn>
      </div>

      <div v-if="rescheduling" class="mt-5">
        <label class="label" for="new-date">Új nap</label>
        <v-text-field density="compact" type="date" id="new-date" v-model="date" :min="toISO(new Date())" class="mb-4 w-48 mt-0" />
        <p v-if="slots.length === 0" class="text-body-medium text-medium-emphasis">Ezen a napon nincs szabad időpont.</p>
        <div v-else class="mb-4 d-flex flex-wrap ga-2" role="radiogroup" aria-label="Új időpont">
          <button
            v-for="s in slots"
            :key="s"
            type="button"
            role="radio"
            :aria-checked="time === s"
            class="h-10 w-68 cursor-pointer rounded-lg px-3 text-body-medium font-weight-medium"
            :class="time === s ? 'bc-brand bg-primary text-white' : 'bc-line bg-white'"
            @click="time = s"
          >
            {{ s }}
          </button>
        </div>
        <v-btn color="primary" type="button" :disabled="!time || busy" @click="reschedule">Áthelyezés megerősítése</v-btn>
      </div>
    </v-card>

    <v-card tag="p" v-else-if="appointment.status === 'pending' || appointment.status === 'confirmed'" class="mt-5 text-body-medium text-medium-emphasis pa-6">
      A módosítási és lemondási határidő lejárt
      <template v-if="appointment.policy.deadline_at"> ({{ appointment.policy.deadline_at.slice(0, 16).replace('T', ' ') }})</template>. Kérjük, vedd fel a kapcsolatot a vállalkozással{{ appointment.business.phone ? ': ' + appointment.business.phone : '' }}.
    </v-card>

    <p class="mt-4 text-body-small text-medium-emphasis">{{ appointment.policy.refund_policy_text }}</p>
  </template>
</template>
