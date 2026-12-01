<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PassCodeField from '@/components/PassCodeField.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { embedHost } from '@/lib/embed'
import { dateOf, parseISO, timeOf } from '@/lib/dates'
import { formatHuf } from '@/types/offering'
import type { PublicBooked, PublicGroupSession } from '@/types/public'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

/** Csoportos alkalmak a nyilvános foglalási oldalon: lista, majd jelentkezés a kiválasztott alkalomra. */
const props = defineProps<{ slug: string }>()
const router = useRouter()

const sessions = ref<PublicGroupSession[]>([])
const loading = ref(true)
const chosenId = ref<number | null>(null)
const accepted = ref(false)
const passCode = ref('')
const passCovered = ref(false)
const marketing = ref(false)
const termsError = ref('')
const form = useForm({ customer_name: '', customer_email: '', customer_phone: '', notes: '' })

onMounted(async () => {
  try {
    sessions.value = await api<PublicGroupSession[]>(`/public/businesses/${props.slug}/group-sessions`)
  } finally {
    loading.value = false
  }
})

const chosen = computed(() => sessions.value.find((s) => s.id === chosenId.value))
const day = (iso: string) => parseISO(dateOf(iso)).toLocaleDateString('hu-HU', { month: 'long', day: 'numeric', weekday: 'long' })

// Napok szerint csoportosítva.
const grouped = computed(() => {
  const map = new Map<string, PublicGroupSession[]>()
  for (const s of sessions.value) {
    const key = dateOf(s.starts_at)
    map.set(key, [...(map.get(key) ?? []), s])
  }
  return [...map.entries()]
})

async function submit() {
  termsError.value = accepted.value ? '' : 'A jelentkezéshez fogadd el az adatkezelési tájékoztatót.'
  if (termsError.value || !chosen.value) return
  const v = form.values
  let booked: PublicBooked | undefined
  const ok = await form.submit(async () => {
    booked = await api<PublicBooked>(`/public/businesses/${props.slug}/group-sessions/${chosen.value!.id}/bookings`, {
      method: 'POST',
      json: { customer_name: v.customer_name, customer_email: v.customer_email, customer_phone: v.customer_phone || null, notes: v.notes || null, pass_code: passCode.value.trim() || null, marketing_consent: marketing.value, embed_host: embedHost() },
    })
  })
  if (!ok || !booked) return
  if (booked.checkout_url) window.location.href = booked.checkout_url
  else await router.push(`/booking/${props.slug}/confirmation/${booked.manage_token}`)
}
</script>

<template>
  <LoadingSpinner v-if="loading" />

  <section v-else-if="!chosen">
    <h2 class="mb-3 mt-0 font-display text-headline-small font-weight-bold">Csoportos alkalmak</h2>
    <v-card tag="p" v-if="sessions.length === 0" class="text-medium-emphasis pa-6">Jelenleg nincs meghirdetett alkalom.</v-card>
    <div v-for="[date, list] in grouped" :key="date" class="mb-5">
      <h3 class="text-body-medium font-weight-bold mb-1 text-capitalize">{{ day(list[0]!.starts_at) }}</h3>
      <ul class="ma-0 d-grid list-none ga-3 pa-0">
        <li v-for="g in list" :key="g.id">
          <v-card tag="button" type="button" :disabled="g.full" @click="chosenId = g.id" class="d-flex w-100 cursor-pointer align-center justify-space-between ga-4 pa-4 text-left">
            <span class="d-flex align-center ga-3">
              <span class="h-10 w-6 flex-shrink-0 rounded-pill" :style="{ background: g.service.color }" />
              <span>
                <b class="d-block">{{ g.service.name }}</b>
                <span class="d-block text-body-medium text-medium-emphasis">{{ timeOf(g.starts_at) }}–{{ timeOf(g.ends_at) }}{{ g.staff_name ? ' · ' + g.staff_name : '' }}</span>
                <span v-if="g.deposit_label" class="d-block text-body-small font-weight-medium text-warning">{{ g.deposit_label }}</span>
              </span>
            </span>
            <span class="flex-shrink-0 text-right text-body-medium">
              <b>{{ formatHuf(g.price_huf) }}</b><br />
              <span :class="g.full ? 'font-weight-medium text-error' : 'text-medium-emphasis'">{{ g.full ? 'Betelt' : g.places_left + ' szabad hely' }}</span>
            </span>
          </v-card>
        </li>
      </ul>
    </div>
  </section>

  <form v-else novalidate @submit.prevent="submit">
    <h2 class="mb-4 mt-0 font-display text-headline-small font-weight-bold">Jelentkezés</h2>
    <v-card class="mb-5 pa-4 text-body-medium">
      <b>{{ chosen.service.name }}</b><br />
      {{ day(chosen.starts_at) }}, {{ timeOf(chosen.starts_at) }}–{{ timeOf(chosen.ends_at) }}{{ chosen.staff_name ? ' · ' + chosen.staff_name : '' }} · <b>{{ formatHuf(chosen.price_huf) }}</b>
      <p v-if="chosen.service.description" class="mb-0 mt-2 text-medium-emphasis">{{ chosen.service.description }}</p>
      <p v-if="chosen.notes" class="mb-0 mt-2 text-medium-emphasis">{{ chosen.notes }}</p>
    </v-card>

    <FormMessage :text="form.message.value || form.error('group_session')" />
    <FormMessage v-if="chosen.requires_payment && !passCovered" :text="`Ehhez az alkalomhoz előleg szükséges (${chosen.deposit_label}).`" />

    <v-card class="pa-6">
      <v-text-field label="Neved" :error-messages="form.error('customer_name')" id="gname" v-model="form.values.customer_name" autocomplete="name" />
      <v-text-field type="email" label="E-mail címed" :error-messages="form.error('customer_email')" hint="Ide küldjük a visszaigazolást." persistent-hint id="gemail" v-model="form.values.customer_email" autocomplete="email" />
      <v-text-field type="tel" label="Telefonszámod" :error-messages="form.error('customer_phone')" hint="opcionális" persistent-hint id="gphone" v-model="form.values.customer_phone" autocomplete="tel" />
      <v-textarea label="Megjegyzés" :error-messages="form.error('notes')" hint="opcionális" persistent-hint id="gnotes" v-model="form.values.notes" class="h-20 py-3" />

      <PassCodeField v-model="passCode" v-model:covered="passCovered" :slug="slug" :service-id="chosen.service.id" :error="form.error('pass_code')" />
      <v-checkbox v-model="marketing" class="mb-3"><template #label><span>Kérek e-mailt az ajánlatokról és akciókról (bármikor leiratkozhatsz).</span></template></v-checkbox>
      <v-checkbox v-model="accepted" class="mb-1"><template #label><span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-weight-medium text-primary">adatkezelési tájékoztatót</a>.</span></template></v-checkbox>
      <p v-if="termsError" class="mb-3 fs-13 font-weight-medium text-error" role="alert">{{ termsError }}</p>

      <div class="mt-4 d-flex ga-3">
        <v-btn variant="outlined" type="button" @click="chosenId = null">← Vissza</v-btn>
        <v-btn color="primary" type="submit" :disabled="form.busy.value" class="flex-grow-1">{{ form.busy.value ? 'Jelentkezés…' : 'Jelentkezés megerősítése' }}</v-btn>
      </div>
    </v-card>
  </form>
</template>
