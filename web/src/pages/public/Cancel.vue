<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PublicAppointmentCard from '@/components/PublicAppointmentCard.vue'
import { api, ApiError } from '@/lib/api'
import type { PublicAppointment } from '@/types/public'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

/** A levélben lévő "csak lemondani szeretném" link (cancel_token): megerősítés után lemond; a /booking/cancelled/:token a lemondott állapot. */
const route = useRoute()
const token = route.params.token as string
const appointment = ref<PublicAppointment | null>(null)
const error = ref('')
const busy = ref(false)

onMounted(async () => {
  try {
    appointment.value = await api<PublicAppointment>(`/public/cancellations/${token}`)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A foglalás nem található.'
  }
})

async function cancel() {
  busy.value = true
  error.value = ''
  try {
    appointment.value = await api<PublicAppointment>(`/public/cancellations/${token}`, { method: 'POST' })
  } catch (e) {
    error.value = e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'A lemondás nem sikerült.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <FormMessage :text="error" />
  <LoadingSpinner v-if="!appointment && !error" />
  <template v-if="appointment">
    <h1 class="mb-5 mt-0 font-display fs-30 font-weight-bold">{{ appointment.status === 'cancelled' ? 'A foglalás lemondva' : 'Foglalás lemondása' }}</h1>
    <PublicAppointmentCard :appointment="appointment" />
    <div v-if="appointment.can_cancel" class="mt-5">
      <p class="text-body-medium text-medium-emphasis">Biztosan lemondod ezt a foglalást? A lemondás nem vonható vissza.</p>
      <v-btn color="primary" type="button" :disabled="busy" @click="cancel" class="bg-error">Igen, lemondom</v-btn>
    </div>
    <v-card tag="p" v-else-if="appointment.status !== 'cancelled'" class="mt-5 text-body-medium text-medium-emphasis pa-6">Ez a foglalás már nem mondható le a linken – kérjük, vedd fel a kapcsolatot a vállalkozással.</v-card>
    <p v-if="appointment.status === 'cancelled'" class="mt-5">
      <RouterLink :to="`/booking/${appointment.business.slug}`" class="font-weight-medium text-primary">Új időpont foglalása →</RouterLink>
    </p>
  </template>
</template>
