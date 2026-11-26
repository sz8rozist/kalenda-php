<script setup lang="ts">
import { formatHuf } from '@/types/offering'
import { PUBLIC_STATUS_LABEL, type PublicAppointment } from '@/types/public'

defineProps<{ appointment: PublicAppointment }>()

const fmt = (iso: string) => `${iso.slice(0, 10).replaceAll('-', '. ')}. ${iso.slice(11, 16)}`
const TONE: Record<PublicAppointment['status'], string> = {
  pending: 'bg-warn-soft text-warn',
  confirmed: 'bg-ok-soft text-ok',
  completed: 'bg-brand-soft text-brand',
  cancelled: 'bg-danger-soft text-danger',
  no_show: 'bg-danger-soft text-danger',
}
</script>

<template>
  <section class="card">
    <span class="mb-4 inline-block rounded-full px-3 py-1 text-sm font-bold" :class="TONE[appointment.status]">{{ PUBLIC_STATUS_LABEL[appointment.status] }}</span>
    <dl class="m-0 grid grid-cols-[120px_1fr] gap-x-4 gap-y-2.5 text-sm">
      <dt class="text-muted">Szolgáltatás</dt>
      <dd class="m-0 font-semibold">{{ appointment.service.name }}</dd>
      <template v-if="appointment.addons.length">
        <dt class="text-muted">Kiegészítők</dt>
        <dd class="m-0">{{ appointment.addons.map((a) => `${a.name} (${formatHuf(a.price_huf)})`).join(', ') }}</dd>
      </template>
      <dt class="text-muted">Szakember</dt>
      <dd class="m-0 font-semibold">{{ appointment.staff.name }}</dd>
      <dt class="text-muted">Időpont</dt>
      <dd class="m-0 font-semibold">{{ fmt(appointment.starts_at) }} – {{ appointment.ends_at.slice(11, 16) }}</dd>
      <dt class="text-muted">Helyszín</dt>
      <dd class="m-0 font-semibold">
        {{ appointment.business.name }}<br /><span class="font-normal text-muted">{{ [appointment.business.address, appointment.business.city].filter(Boolean).join(', ') }}</span>
      </dd>
      <template v-if="appointment.total_price_huf">
        <dt class="text-muted">Ár</dt>
        <dd class="m-0 font-semibold">{{ formatHuf(appointment.total_price_huf) }}</dd>
      </template>
      <template v-if="appointment.notes">
        <dt class="text-muted">Megjegyzés</dt>
        <dd class="m-0">{{ appointment.notes }}</dd>
      </template>
    </dl>
  </section>
</template>
