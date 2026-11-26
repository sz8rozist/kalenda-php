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
  pending: 'bg-warn-soft text-warn',
  confirmed: 'bg-ok-soft text-ok',
  completed: 'bg-brand-soft text-brand',
  cancelled: 'bg-danger-soft text-danger',
  no_show: 'bg-danger-soft text-danger',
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
    <template #actions><RouterLink :to="`/business/${businessId}/calendar`" class="btn-ghost no-underline">← Naptár</RouterLink></template>
  </PageHeader>

  <FormMessage :text="error" />
  <FormMessage :text="notice" tone="ok" />
  <LoadingSpinner v-if="!detail && !error" />

  <div v-if="detail && a" class="grid max-w-[920px] gap-5 lg:grid-cols-[1fr_320px]">
    <div class="grid gap-5">
      <section class="card">
        <div class="mb-4 flex flex-wrap items-center gap-3">
          <span class="rounded-full px-3 py-1 text-sm font-bold" :class="STATUS_TONE[a.status]">{{ STATUS_LABEL[a.status] }}</span>
          <span v-if="a.group_session_id" class="rounded-full bg-brand-soft px-3 py-1 text-sm font-semibold text-brand">csoportos alkalom</span>
        </div>
        <dl class="m-0 grid grid-cols-[130px_1fr] gap-x-4 gap-y-2.5 text-sm">
          <dt class="text-muted">Szolgáltatás</dt>
          <dd class="m-0 font-semibold"><span v-if="a.service" class="mr-2 inline-block size-3 rounded-full" :style="{ background: a.service.color }" />{{ a.service?.name }} · {{ a.service?.duration_minutes }} perc</dd>
          <dt v-if="!business.current?.is_solo" class="text-muted">Munkatárs</dt>
          <dd v-if="!business.current?.is_solo" class="m-0 font-semibold">{{ a.staff?.name }}</dd>
          <dt class="text-muted">Időpont</dt>
          <dd class="m-0 font-semibold">{{ fmt(a.starts_at) }} – {{ a.ends_at.slice(11, 16) }}</dd>
          <dt class="text-muted">Ügyfél</dt>
          <dd class="m-0 font-semibold">{{ a.customer?.name }}<br /><span class="font-normal text-muted">{{ [a.customer?.email, a.customer?.phone].filter(Boolean).join(' · ') }}</span></dd>
          <template v-if="a.addons?.length">
            <dt class="text-muted">Kiegészítők</dt>
            <dd class="m-0">{{ a.addons.map((x) => `${x.name} (${formatHuf(x.price_huf)})`).join(', ') }}</dd>
          </template>
          <template v-if="a.notes">
            <dt class="text-muted">Megjegyzés</dt>
            <dd class="m-0">{{ a.notes }}</dd>
          </template>
        </dl>
      </section>

      <section v-if="actions.length" class="card">
        <h2 class="mb-3 mt-0 font-display text-lg font-bold">Státusz módosítása</h2>
        <div class="flex flex-wrap gap-2">
          <button v-for="act in actions" :key="act.status + act.label" type="button" :class="act.danger ? 'btn-ghost !text-danger' : 'btn-primary'" :disabled="busy" @click="change(act.status)">{{ act.label }}</button>
        </div>
      </section>
    </div>

    <aside class="grid content-start gap-5">
      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-lg font-bold">Fizetés</h2>
        <dl class="m-0 grid grid-cols-[1fr_auto] gap-x-4 gap-y-2 text-sm">
          <dt class="text-muted">{{ detail.payment.covered_by_pass ? 'Fizetendő (bérlet fedezi)' : 'Ár' }}</dt>
          <dd class="m-0 text-right font-semibold">{{ formatHuf(detail.payment.total_huf) }}</dd>
          <dt class="text-muted">Befizetve</dt>
          <dd class="m-0 text-right font-semibold text-ok">{{ formatHuf(detail.payment.paid_huf) }}</dd>
          <dt class="text-muted">Hátralék</dt>
          <dd class="m-0 text-right font-bold" :class="detail.payment.due_huf > 0 ? 'text-warn' : ''">{{ formatHuf(detail.payment.due_huf) }}</dd>
        </dl>
        <ul v-if="detail.payment.payments.length" class="m-0 mt-3 list-none border-t border-line-soft p-0 pt-3 text-sm">
          <li v-for="(p, i) in detail.payment.payments" :key="i" class="flex justify-between py-0.5">
            <span class="text-muted">{{ p.method }} · {{ fmt(p.paid_at) }}</span><span class="font-semibold">{{ formatHuf(p.amount_huf) }}</span>
          </li>
        </ul>
      </section>

      <section class="card">
        <h2 class="mb-2 mt-0 font-display text-lg font-bold">Ügyfél-link</h2>
        <p class="mb-3 mt-0 text-sm text-muted">Az ügyfél ezen a linken módosíthatja vagy mondhatja le a foglalását.</p>
        <button type="button" class="btn-ghost w-full" @click="copyLink">Link másolása</button>
      </section>
    </aside>
  </div>
</template>
