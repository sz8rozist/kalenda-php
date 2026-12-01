<script setup lang="ts">
import { formatHuf } from '@/types/offering'
import { PUBLIC_STATUS_LABEL, type PublicAppointment } from '@/types/public'

defineProps<{ appointment: PublicAppointment }>()

const fmt = (iso: string) => `${iso.slice(0, 10).replaceAll('-', '. ')}. ${iso.slice(11, 16)}`
const TONE: Record<PublicAppointment['status'], string> = {
  pending: 'bg-warn-soft text-warning',
  confirmed: 'bg-success-soft text-success',
  completed: 'bg-brand-soft text-primary',
  cancelled: 'bg-danger-soft text-error',
  no_show: 'bg-danger-soft text-error',
}
</script>

<template>
  <v-card tag="section" class="pa-6">
    <span class="mb-4 d-inline-block rounded-pill px-3 py-1 text-body-medium font-weight-bold" :class="TONE[appointment.status]">{{ PUBLIC_STATUS_LABEL[appointment.status] }}</span>
    <dl class="ma-0 d-grid cols-xf3e258 gc-4 gr-3 text-body-medium">
      <dt class="text-medium-emphasis">Szolgáltatás</dt>
      <dd class="ma-0 font-weight-medium">{{ appointment.service.name }}</dd>
      <template v-if="appointment.addons.length">
        <dt class="text-medium-emphasis">Kiegészítők</dt>
        <dd class="ma-0">{{ appointment.addons.map((a) => `${a.name} (${formatHuf(a.price_huf)})`).join(', ') }}</dd>
      </template>
      <dt class="text-medium-emphasis">Szakember</dt>
      <dd class="ma-0 font-weight-medium">{{ appointment.staff.name }}</dd>
      <dt class="text-medium-emphasis">Időpont</dt>
      <dd class="ma-0 font-weight-medium">{{ fmt(appointment.starts_at) }} – {{ appointment.ends_at.slice(11, 16) }}</dd>
      <dt class="text-medium-emphasis">Helyszín</dt>
      <dd class="ma-0 font-weight-medium">
        {{ appointment.business.name }}<br /><span class="font-weight-regular text-medium-emphasis">{{ [appointment.business.address, appointment.business.city].filter(Boolean).join(', ') }}</span>
      </dd>
      <template v-if="appointment.total_price_huf">
        <dt class="text-medium-emphasis">Ár</dt>
        <dd class="ma-0 font-weight-medium">{{ formatHuf(appointment.total_price_huf) }}</dd>
      </template>
      <template v-if="appointment.notes">
        <dt class="text-medium-emphasis">Megjegyzés</dt>
        <dd class="ma-0">{{ appointment.notes }}</dd>
      </template>
    </dl>
  </v-card>
</template>
