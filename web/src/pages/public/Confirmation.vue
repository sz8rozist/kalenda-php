<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PublicAppointmentCard from '@/components/PublicAppointmentCard.vue'
import { api, ApiError } from '@/lib/api'
import { bookingBase } from '@/lib/embed'
import type { PublicAppointment } from '@/types/public'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const slug = route.params.slug as string
const token = route.params.token as string
const appointment = ref<PublicAppointment | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    appointment.value = await api<PublicAppointment>(`/public/bookings/${token}`)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A foglalás nem található.'
  }
})
</script>

<template>
  <FormMessage :text="error" />
  <LoadingSpinner v-if="!appointment && !error" />
  <template v-if="appointment">
    <div class="mb-6 text-center">
      <div class="mx-auto mb-3 grid size-14 place-items-center rounded-full bg-ok-soft text-3xl text-ok" aria-hidden="true">✓</div>
      <h1 class="m-0 font-display text-[30px] font-extrabold">Köszönjük a foglalást!</h1>
      <p class="mb-0 mt-2 text-muted">
        A visszaigazolást elküldtük ide: <b>{{ appointment.customer.email }}</b>.
        <template v-if="appointment.status === 'pending'"> A vállalkozás hamarosan megerősíti az időpontot.</template>
      </p>
    </div>

    <PublicAppointmentCard :appointment="appointment" />

    <div class="mt-5 flex flex-wrap gap-3">
      <RouterLink :to="`/booking/manage/${token}`" class="btn-primary no-underline">Foglalás kezelése</RouterLink>
      <RouterLink
        :to="{ path: `${bookingBase()}/${slug}`, query: { service: appointment.service.id, staff: appointment.staff.id } }"
        class="btn-ghost no-underline"
        >Újabb foglalás</RouterLink
      >
    </div>
    <p class="mt-4 text-sm text-muted">Az összes foglalásodat a <RouterLink to="/foglalasaim" class="font-semibold text-brand">Foglalásaim</RouterLink> oldalon látod.</p>
    <p class="mt-4 text-sm text-muted">Az időpont módosításához vagy lemondásához a levélben kapott linket is használhatod – jelszó nélkül.</p>
  </template>
</template>
