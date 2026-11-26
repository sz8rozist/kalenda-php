<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { api, ApiError } from '@/lib/api'
import { STATUS_LABEL, type AppointmentStatus } from '@/types/booking'
import type { PortalAppointment } from '@/types/staffPortal'
import { ref } from 'vue'

const props = defineProps<{ appointment: PortalAppointment }>()
const emit = defineEmits<{ changed: [appointment: PortalAppointment] }>()

const busy = ref(false)
const message = ref('')
const notice = ref('')
const rescheduling = ref(false)
const date = ref(props.appointment.starts_at.slice(0, 10))
const slots = ref<string[]>([])
const time = ref('')

const fmt = (iso: string) => `${iso.slice(0, 10).replace(/-/g, '. ')}. ${iso.slice(11, 16)}`

async function run<T>(action: () => Promise<T>): Promise<T | null> {
  busy.value = true
  message.value = ''
  notice.value = ''
  try {
    return await action()
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    message.value = Object.values(e.errors)[0]?.[0] ?? e.message
    return null
  } finally {
    busy.value = false
  }
}

async function setStatus(status: AppointmentStatus) {
  if (status === 'cancelled' && !window.confirm('Biztosan lemondod ezt a foglalást? Az ügyfél értesítést kap.')) return
  const res = await run(() => api<{ appointment: PortalAppointment; refunded: boolean }>(`/staff-portal/appointments/${props.appointment.id}/status`, { method: 'PATCH', json: { status } }))
  if (res) {
    emit('changed', { ...res.appointment, can_manage: props.appointment.can_manage && status !== 'cancelled' })
    if (res.refunded) notice.value = 'Az online fizetés visszatérítve.'
  }
}

async function loadSlots() {
  slots.value = (await run(() => api<string[]>(`/staff-portal/appointments/${props.appointment.id}/reschedule-slots?date=${date.value}`))) ?? []
  time.value = slots.value.includes(props.appointment.starts_at.slice(11, 16)) ? props.appointment.starts_at.slice(11, 16) : (slots.value[0] ?? '')
}

async function openReschedule() {
  rescheduling.value = true
  await loadSlots()
}

async function reschedule() {
  const res = await run(() => api<{ appointment: PortalAppointment; changed: boolean }>(`/staff-portal/appointments/${props.appointment.id}/reschedule`, { method: 'PATCH', json: { date: date.value, time: time.value } }))
  if (res) {
    rescheduling.value = false
    emit('changed', { ...res.appointment, can_manage: props.appointment.can_manage })
    notice.value = res.changed ? 'Az időpont áthelyezve, az ügyfél értesítést kapott.' : ''
  }
}
</script>

<template>
  <article class="card !p-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div>
        <div class="font-bold">{{ fmt(appointment.starts_at) }} – {{ appointment.ends_at.slice(11, 16) }}</div>
        <div class="text-sm">{{ appointment.service?.name }} · {{ appointment.customer?.name ?? 'Ügyfél' }}</div>
        <div v-if="appointment.customer?.phone" class="text-sm text-muted">{{ appointment.customer.phone }}</div>
        <div v-if="appointment.notes" class="mt-1 text-sm text-muted">„{{ appointment.notes }}"</div>
      </div>
      <span class="rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-bold text-brand">{{ STATUS_LABEL[appointment.status] }}</span>
    </div>

    <FormMessage :text="message" />
    <FormMessage :text="notice" tone="ok" />

    <div v-if="appointment.can_manage" class="mt-3 flex flex-wrap gap-2">
      <button v-if="appointment.status === 'pending'" type="button" class="btn-primary !h-9 !px-4 !text-sm" :disabled="busy" @click="setStatus('confirmed')">Megerősít</button>
      <button v-if="!appointment.group_session_id" type="button" class="btn-ghost !h-9 !px-4 !text-sm" :disabled="busy" @click="openReschedule">Áthelyezés</button>
      <button type="button" class="btn-ghost !h-9 !px-4 !text-sm" :disabled="busy" @click="setStatus('cancelled')">Lemondás</button>
    </div>
    <div v-else-if="appointment.status === 'confirmed' || appointment.status === 'pending'" class="mt-3 flex flex-wrap gap-2">
      <button type="button" class="btn-primary !h-9 !px-4 !text-sm" :disabled="busy" @click="setStatus('completed')">Teljesítve</button>
      <button type="button" class="btn-ghost !h-9 !px-4 !text-sm" :disabled="busy" @click="setStatus('no_show')">Nem jelent meg</button>
    </div>

    <div v-if="rescheduling" class="mt-3 flex flex-wrap items-end gap-3 border-t border-line-soft pt-3">
      <label class="text-sm font-semibold">Nap<input v-model="date" type="date" class="input mt-1 block" @change="loadSlots" /></label>
      <label class="text-sm font-semibold">Időpont
        <select v-model="time" class="input mt-1 block min-w-[110px]"><option v-for="s in slots" :key="s" :value="s">{{ s }}</option></select>
      </label>
      <button type="button" class="btn-primary !h-9 !px-4 !text-sm" :disabled="busy || !time" @click="reschedule">Mentés</button>
      <button type="button" class="btn-ghost !h-9 !px-4 !text-sm" @click="rescheduling = false">Mégse</button>
    </div>
  </article>
</template>
