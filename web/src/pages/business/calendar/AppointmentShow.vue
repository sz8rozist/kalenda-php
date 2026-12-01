<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api, ApiError } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { STATUS_LABEL, type Appointment, type AppointmentDetail, type AppointmentStatus } from '@/types/booking'
import { formatHuf } from '@/types/offering'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const business = useBusinessStore()
const businessId = route.params.businessId as string
const id = route.params.appointmentId as string

const detail = ref<AppointmentDetail | null>(null)
const error = ref('')
const notice = ref('')
const busy = ref(false)

onMounted(async () => {
  try {
    detail.value = await api<AppointmentDetail>(`/businesses/${businessId}/appointments/${id}`)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A foglalás nem tölthető be.'
  }
})

const a = computed(() => detail.value?.appointment)
const manageUrl = computed(() => `${window.location.origin}/booking/manage/${detail.value?.manage_token}`)

const STATUS_TONE: Record<AppointmentStatus, string> = {
  pending: 'bg-warn-soft text-warning',
  confirmed: 'bg-success-soft text-success',
  completed: 'bg-brand-soft text-primary',
  cancelled: 'bg-danger-soft text-error',
  no_show: 'bg-danger-soft text-error',
}

/** Az aktuális státuszból elérhető átmenetek. */
const actions = computed(() => {
  const s = a.value?.status
  if (!s) return []
  const list: { status: AppointmentStatus; label: string; danger?: boolean }[] = []
  if (s === 'pending') list.push({ status: 'confirmed', label: 'Megerősítés' })
  if (s === 'pending' || s === 'confirmed') list.push({ status: 'completed', label: 'Teljesítve' }, { status: 'no_show', label: 'Nem jelent meg', danger: true })
  if (s !== 'cancelled') list.push({ status: 'cancelled', label: 'Lemondás', danger: true })
  if (s === 'cancelled' || s === 'no_show') list.push({ status: 'confirmed', label: 'Visszaállítás (megerősítve)' })
  return list
})

async function change(status: AppointmentStatus) {
  if (status === 'cancelled' && !window.confirm('Biztosan lemondod ezt a foglalást?')) return
  busy.value = true
  error.value = ''
  try {
    const res = await api<{ appointment: Appointment; refunded: boolean }>(`/businesses/${businessId}/appointments/${id}/status`, { method: 'PATCH', json: { status } })
    detail.value = await api<AppointmentDetail>(`/businesses/${businessId}/appointments/${id}`)
    notice.value = `Státusz: ${STATUS_LABEL[res.appointment.status]}`
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A státusz nem módosítható.'
  } finally {
    busy.value = false
  }
}

async function copyLink() {
  await navigator.clipboard?.writeText(manageUrl.value)
  notice.value = 'A kezelő link a vágólapra került.'
}

const fmt = (iso: string | null) => (iso ? `${iso.slice(0, 10)} ${iso.slice(11, 16)}` : '–')
</script>

<template>
  <PageHeader :title="a ? `${a.customer?.name ?? 'Foglalás'} – ${a.service?.name ?? ''}` : 'Foglalás részletei'" :subtitle="a ? `${fmt(a.starts_at)} – ${a.ends_at.slice(11, 16)}` : undefined">
    <template #actions><v-btn variant="outlined" :to="`/business/${businessId}/calendar`">← Naptár</v-btn></template>
  </PageHeader>

  <FormMessage :text="error" />
  <FormMessage :text="notice" tone="ok" />
  <LoadingSpinner v-if="!detail && !error" />

  <div v-if="detail && a" class="d-grid mw-920 ga-5 cols-lg-split-a">
    <div class="d-grid ga-5">
      <v-card tag="section" class="pa-6">
        <div class="mb-4 d-flex flex-wrap align-center ga-3">
          <span class="rounded-pill px-3 py-1 text-body-medium font-weight-bold" :class="STATUS_TONE[a.status]">{{ STATUS_LABEL[a.status] }}</span>
          <span v-if="a.group_session_id" class="rounded-pill bg-brand-soft px-3 py-1 text-body-medium font-weight-medium text-primary">csoportos alkalom</span>
        </div>
        <dl class="ma-0 d-grid cols-x5fbe25 gc-4 gr-3 text-body-medium">
          <dt class="text-medium-emphasis">Szolgáltatás</dt>
          <dd class="ma-0 font-weight-medium"><span v-if="a.service" class="me-2 d-inline-block sz-12 rounded-pill" :style="{ background: a.service.color }" />{{ a.service?.name }} · {{ a.service?.duration_minutes }} perc</dd>
          <dt v-if="!business.current?.is_solo" class="text-medium-emphasis">Munkatárs</dt>
          <dd v-if="!business.current?.is_solo" class="ma-0 font-weight-medium">{{ a.staff?.name }}</dd>
          <dt class="text-medium-emphasis">Időpont</dt>
          <dd class="ma-0 font-weight-medium">{{ fmt(a.starts_at) }} – {{ a.ends_at.slice(11, 16) }}</dd>
          <dt class="text-medium-emphasis">Ügyfél</dt>
          <dd class="ma-0 font-weight-medium">{{ a.customer?.name }}<br /><span class="font-weight-regular text-medium-emphasis">{{ [a.customer?.email, a.customer?.phone].filter(Boolean).join(' · ') }}</span></dd>
          <template v-if="a.addons?.length">
            <dt class="text-medium-emphasis">Kiegészítők</dt>
            <dd class="ma-0">{{ a.addons.map((x) => `${x.name} (${formatHuf(x.price_huf)})`).join(', ') }}</dd>
          </template>
          <template v-if="a.notes">
            <dt class="text-medium-emphasis">Megjegyzés</dt>
            <dd class="ma-0">{{ a.notes }}</dd>
          </template>
        </dl>
      </v-card>

      <v-card tag="section" v-if="actions.length" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-medium font-weight-bold">Státusz módosítása</h2>
        <div class="d-flex flex-wrap ga-2">
          <v-btn v-for="act in actions" :key="act.status + act.label" type="button" :color="act.danger ? 'error' : 'primary'" :variant="act.danger ? 'outlined' : 'flat'" :disabled="busy" @click="change(act.status)">{{ act.label }}</v-btn>
        </div>
      </v-card>
    </div>

    <aside class="d-grid content-start ga-5">
      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-medium font-weight-bold">Fizetés</h2>
        <dl class="ma-0 d-grid cols-x0a8e4b gc-4 gr-2 text-body-medium">
          <dt class="text-medium-emphasis">{{ detail.payment.covered_by_pass ? 'Fizetendő (bérlet fedezi)' : 'Ár' }}</dt>
          <dd class="ma-0 text-right font-weight-medium">{{ formatHuf(detail.payment.total_huf) }}</dd>
          <dt class="text-medium-emphasis">Befizetve</dt>
          <dd class="ma-0 text-right font-weight-medium text-success">{{ formatHuf(detail.payment.paid_huf) }}</dd>
          <dt class="text-medium-emphasis">Hátralék</dt>
          <dd class="ma-0 text-right font-weight-bold" :class="detail.payment.due_huf > 0 ? 'text-warning' : ''">{{ formatHuf(detail.payment.due_huf) }}</dd>
        </dl>
        <ul v-if="detail.payment.payments.length" class="ma-0 mt-3 list-none border-t bc-soft pa-0 pt-3 text-body-medium">
          <li v-for="(p, i) in detail.payment.payments" :key="i" class="d-flex justify-space-between py-1">
            <span class="text-medium-emphasis">{{ p.method }} · {{ fmt(p.paid_at) }}</span><span class="font-weight-medium">{{ formatHuf(p.amount_huf) }}</span>
          </li>
        </ul>
      </v-card>

      <v-card tag="section" class="pa-6">
        <h2 class="mb-2 mt-0 font-display text-title-medium font-weight-bold">Ügyfél-link</h2>
        <p class="mb-3 mt-0 text-body-medium text-medium-emphasis">Az ügyfél ezen a linken módosíthatja vagy mondhatja le a foglalását.</p>
        <v-btn variant="outlined" type="button" @click="copyLink" class="w-100">Link másolása</v-btn>
      </v-card>
    </aside>
  </div>
</template>
