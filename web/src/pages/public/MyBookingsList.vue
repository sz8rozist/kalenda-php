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
  pending: 'bg-warn-soft text-warn',
  confirmed: 'bg-ok-soft text-ok',
  completed: 'bg-brand-soft text-brand',
  cancelled: 'bg-danger-soft text-danger',
  no_show: 'bg-danger-soft text-danger',
}
</script>

<template>
  <h1 class="mb-1 mt-0 font-display text-[30px] font-extrabold">Foglalásaim</h1>
  <p v-if="email" class="mb-6 mt-0 text-muted">{{ email }}</p>

  <template v-if="error">
    <FormMessage :text="error" />
    <RouterLink to="/foglalasaim" class="btn-primary no-underline">Új link kérése</RouterLink>
  </template>
  <LoadingSpinner v-else-if="!bookings" />
  <template v-else>
    <p v-if="bookings.length === 0" class="card text-muted">Ezzel a címmel nincs foglalás.</p>

    <template v-for="section in [{ title: 'Közelgő foglalások', rows: upcoming }, { title: 'Korábbi és lemondott foglalások', rows: past }]" :key="section.title">
      <template v-if="section.rows.length">
        <h2 class="mb-3 mt-8 font-display text-xl font-bold first:mt-0">{{ section.title }}</h2>
        <ul class="m-0 grid list-none gap-3 p-0">
          <li v-for="b in section.rows" :key="b.manage_token" class="card !p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <b>{{ b.service.name }}</b>
                <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold" :class="TONE[b.status]">{{ PUBLIC_STATUS_LABEL[b.status] }}</span>
                <div class="text-sm text-muted">{{ b.business.name }}{{ b.business.city ? ', ' + b.business.city : '' }} · {{ b.staff.name }}</div>
                <div class="text-sm font-semibold">{{ fmt(b.starts_at) }}<span v-if="b.total_price_huf" class="font-normal text-muted"> · {{ formatHuf(b.total_price_huf) }}</span></div>
                <div v-if="b.payment.status === 'pending' && (b.payment.amount_huf ?? 0) > 0 && live(b)" class="mt-1 text-sm font-semibold text-warn">Előleg fizetésre vár: {{ formatHuf(b.payment.amount_huf) }}</div>
              </div>
              <RouterLink :to="`/booking/manage/${b.manage_token}`" class="btn-ghost no-underline">Kezelés</RouterLink>
            </div>
          </li>
        </ul>
      </template>
    </template>
  </template>
</template>
