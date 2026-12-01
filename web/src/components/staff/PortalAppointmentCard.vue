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
  <v-card tag="article" class="pa-4">
    <div class="d-flex flex-wrap align-start justify-space-between ga-2">
      <div>
        <div class="font-weight-bold">{{ fmt(appointment.starts_at) }} – {{ appointment.ends_at.slice(11, 16) }}</div>
        <div class="text-body-medium">{{ appointment.service?.name }} · {{ appointment.customer?.name ?? 'Ügyfél' }}</div>
        <div v-if="appointment.customer?.phone" class="text-body-medium text-medium-emphasis">{{ appointment.customer.phone }}</div>
        <div v-if="appointment.notes" class="mt-1 text-body-medium text-medium-emphasis">„{{ appointment.notes }}"</div>
      </div>
      <span class="rounded-pill bg-brand-soft px-3 py-1 text-body-small font-weight-bold text-primary">{{ STATUS_LABEL[appointment.status] }}</span>
    </div>

    <FormMessage :text="message" />
    <FormMessage :text="notice" tone="ok" />

    <div v-if="appointment.can_manage" class="mt-3 d-flex flex-wrap ga-2">
      <v-btn color="primary" size="small" v-if="appointment.status === 'pending'" type="button" :disabled="busy" @click="setStatus('confirmed')" class="text-body-medium">Megerősít</v-btn>
      <v-btn variant="outlined" size="small" v-if="!appointment.group_session_id" type="button" :disabled="busy" @click="openReschedule" class="text-body-medium">Áthelyezés</v-btn>
      <v-btn variant="outlined" size="small" type="button" :disabled="busy" @click="setStatus('cancelled')" class="text-body-medium">Lemondás</v-btn>
    </div>
    <div v-else-if="appointment.status === 'confirmed' || appointment.status === 'pending'" class="mt-3 d-flex flex-wrap ga-2">
      <v-btn color="primary" size="small" type="button" :disabled="busy" @click="setStatus('completed')" class="text-body-medium">Teljesítve</v-btn>
      <v-btn variant="outlined" size="small" type="button" :disabled="busy" @click="setStatus('no_show')" class="text-body-medium">Nem jelent meg</v-btn>
    </div>

    <div v-if="rescheduling" class="mt-3 d-flex flex-wrap align-end ga-3 border-t bc-soft pt-3">
      <v-text-field type="date" label="Nap" v-model="date" @change="loadSlots" class="mt-1 d-block text-body-medium font-weight-medium" />
      <v-select label="Időpont" :items="slots.map((s) => ({ title: `${s}`, value: s }))" v-model="time" class="mt-1 d-block w-110 text-body-medium font-weight-medium" />
      <v-btn color="primary" size="small" type="button" :disabled="busy || !time" @click="reschedule" class="text-body-medium">Mentés</v-btn>
      <v-btn variant="outlined" size="small" type="button" @click="rescheduling = false" class="text-body-medium">Mégse</v-btn>
    </div>
  </v-card>
</template>
