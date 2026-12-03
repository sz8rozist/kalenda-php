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
      <div class="mx-auto mb-3 d-grid sz-56 pic rounded-pill bg-success-soft text-headline-medium text-success" aria-hidden="true">✓</div>
      <h1 class="ma-0 font-display fs-30 font-weight-bold">Köszönjük a foglalást!</h1>
      <p class="mb-0 mt-2 text-medium-emphasis">
        A visszaigazolást elküldtük ide: <b>{{ appointment.customer.email }}</b>.
        <template v-if="appointment.status === 'pending'"> A vállalkozás hamarosan megerősíti az időpontot.</template>
      </p>
    </div>

    <PublicAppointmentCard :appointment="appointment" />

    <div class="mt-5 d-flex flex-wrap ga-3">
      <v-btn color="primary" :to="`/booking/manage/${token}`">Foglalás kezelése</v-btn>
      <v-btn variant="outlined" :to="{ path: `${bookingBase()}/${slug}`, query: { service: appointment.service.id, staff: appointment.staff.id } }" prepend-icon="$plus">Újabb foglalás</v-btn>
    </div>
    <p class="mt-4 text-body-medium text-medium-emphasis">Az összes foglalásodat a <RouterLink to="/foglalasaim" class="font-weight-medium text-primary">Foglalásaim</RouterLink> oldalon látod.</p>
    <p class="mt-4 text-body-medium text-medium-emphasis">Az időpont módosításához vagy lemondásához a levélben kapott linket is használhatod – jelszó nélkül.</p>
  </template>
</template>
