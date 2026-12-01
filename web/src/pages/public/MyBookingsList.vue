<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import { api, ApiError } from '@/lib/api'
import { formatHuf } from '@/types/offering'
import { PUBLIC_STATUS_LABEL, type PublicAppointment } from '@/types/public'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

type Booking = PublicAppointment & { manage_token: string }

const token = useRoute().params.token as string
const email = ref('')
const bookings = ref<Booking[] | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    const res = await api<{ email: string; bookings: Booking[] }>(`/public/my-bookings/${token}`)
    email.value = res.email
    bookings.value = res.bookings
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A foglalások nem tölthetők be.'
  }
})

// Helyi idő, jelölés nélkül: a szöveges összehasonlítás elég (ÉÉÉÉ-HH-NNTÓÓ:PP)
const nowLocal = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16)
const live = (b: Booking) => ['pending', 'confirmed'].includes(b.status)
const upcoming = computed(() => (bookings.value ?? []).filter((b) => live(b) && b.starts_at.slice(0, 16) >= nowLocal).sort((a, b) => a.starts_at.localeCompare(b.starts_at)))
const past = computed(() => (bookings.value ?? []).filter((b) => !(live(b) && b.starts_at.slice(0, 16) >= nowLocal)))

const fmt = (iso: string) => `${iso.slice(0, 10).replaceAll('-', '. ')}. ${iso.slice(11, 16)}`
const TONE: Record<string, string> = {
  pending: 'bg-warn-soft text-warning',
  confirmed: 'bg-success-soft text-success',
  completed: 'bg-brand-soft text-primary',
  cancelled: 'bg-danger-soft text-error',
  no_show: 'bg-danger-soft text-error',
}
</script>

<template>
  <h1 class="mb-1 mt-0 font-display fs-30 font-weight-bold">Foglalásaim</h1>
  <p v-if="email" class="mb-6 mt-0 text-medium-emphasis">{{ email }}</p>

  <template v-if="error">
    <FormMessage :text="error" />
    <v-btn color="primary" to="/foglalasaim">Új link kérése</v-btn>
  </template>
  <LoadingSpinner v-else-if="!bookings" />
  <template v-else>
    <v-card tag="p" v-if="bookings.length === 0" class="text-medium-emphasis pa-6">Ezzel a címmel nincs foglalás.</v-card>

    <template v-for="section in [{ title: 'Közelgő foglalások', rows: upcoming }, { title: 'Korábbi és lemondott foglalások', rows: past }]" :key="section.title">
      <template v-if="section.rows.length">
        <h2 class="mb-3 mt-8 font-display text-title-large font-weight-bold first-mt0">{{ section.title }}</h2>
        <ul class="ma-0 d-grid list-none ga-3 pa-0">
          <v-card tag="li" v-for="b in section.rows" :key="b.manage_token" class="pa-4">
            <div class="d-flex flex-wrap align-center justify-space-between ga-3">
              <div>
                <b>{{ b.service.name }}</b>
                <span class="ms-2 rounded-pill px-2 py-1 text-body-small font-weight-medium" :class="TONE[b.status]">{{ PUBLIC_STATUS_LABEL[b.status] }}</span>
                <div class="text-body-medium text-medium-emphasis">{{ b.business.name }}{{ b.business.city ? ', ' + b.business.city : '' }} · {{ b.staff.name }}</div>
                <div class="text-body-medium font-weight-medium">{{ fmt(b.starts_at) }}<span v-if="b.total_price_huf" class="font-weight-regular text-medium-emphasis"> · {{ formatHuf(b.total_price_huf) }}</span></div>
                <div v-if="b.payment.status === 'pending' && (b.payment.amount_huf ?? 0) > 0 && live(b)" class="mt-1 text-body-medium font-weight-medium text-warning">Előleg fizetésre vár: {{ formatHuf(b.payment.amount_huf) }}</div>
              </div>
              <v-btn variant="outlined" :to="`/booking/manage/${b.manage_token}`">Kezelés</v-btn>
            </div>
          </v-card>
        </ul>
      </template>
    </template>
  </template>
</template>
