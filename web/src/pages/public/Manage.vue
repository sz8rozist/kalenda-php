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
  <h1 class="mb-5 mt-0 font-display text-[30px] font-extrabold">Foglalásod</h1>
  <FormMessage :text="error" />
  <FormMessage :text="notice" tone="ok" />
  <a v-if="backHost" :href="backHost" class="btn-ghost mb-5 inline-block no-underline">← Vissza az oldalra</a>
  <LoadingSpinner v-if="!appointment && !error" />

  <template v-if="appointment">
    <PublicAppointmentCard :appointment="appointment" />

    <section v-if="appointment.payment.status === 'pending' && (appointment.payment.amount_huf ?? 0) > 0 && ['pending', 'confirmed'].includes(appointment.status)" class="card mt-5 flex flex-wrap items-center justify-between gap-3">
      <div>
        <b>Az előleg még nincs kifizetve</b>
        <div class="text-sm text-muted">A foglalás az előleg megfizetésével érvényes: {{ formatHuf(appointment.payment.amount_huf) }}.</div>
      </div>
      <button type="button" class="btn-primary" :disabled="busy" @click="payNow">Fizetés most</button>
    </section>

    <section v-if="appointment.can_modify || appointment.can_cancel" class="card mt-5">
      <div class="flex flex-wrap gap-3">
        <button v-if="appointment.can_modify" type="button" class="btn-primary" @click="rescheduling = !rescheduling">Időpont módosítása</button>
        <button v-if="appointment.can_cancel" type="button" class="btn-ghost !text-danger" :disabled="busy" @click="cancel">Foglalás lemondása</button>
      </div>

      <div v-if="rescheduling" class="mt-5">
        <label class="label" for="new-date">Új nap</label>
        <input id="new-date" v-model="date" type="date" class="input mb-4 !w-48" :min="toISO(new Date())" />
        <p v-if="slots.length === 0" class="text-sm text-muted">Ezen a napon nincs szabad időpont.</p>
        <div v-else class="mb-4 flex flex-wrap gap-2" role="radiogroup" aria-label="Új időpont">
          <button
            v-for="s in slots"
            :key="s"
            type="button"
            role="radio"
            :aria-checked="time === s"
            class="h-10 min-w-[68px] cursor-pointer rounded-xl border-[1.5px] px-3 text-sm font-semibold"
            :class="time === s ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink'"
            @click="time = s"
          >
            {{ s }}
          </button>
        </div>
        <button type="button" class="btn-primary" :disabled="!time || busy" @click="reschedule">Áthelyezés megerősítése</button>
      </div>
    </section>

    <p v-else-if="appointment.status === 'pending' || appointment.status === 'confirmed'" class="card mt-5 text-sm text-muted">
      A módosítási és lemondási határidő lejárt
      <template v-if="appointment.policy.deadline_at"> ({{ appointment.policy.deadline_at.slice(0, 16).replace('T', ' ') }})</template>. Kérjük, vedd fel a kapcsolatot a vállalkozással{{ appointment.business.phone ? ': ' + appointment.business.phone : '' }}.
    </p>

    <p class="mt-4 text-xs text-muted">{{ appointment.policy.refund_policy_text }}</p>
  </template>
</template>
