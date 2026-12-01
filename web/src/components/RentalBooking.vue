<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PassCodeField from '@/components/PassCodeField.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { embedHost } from '@/lib/embed'
import { addDays, DAY_SHORT, toISO } from '@/lib/dates'
import type { Slot } from '@/types/booking'
import { formatHuf } from '@/types/offering'
import type { PublicBooked, PublicRental } from '@/types/public'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

/** Pálya- / teremfoglalás: bérlés → pálya → nap és időtartam → kezdés → adatok. */
const props = defineProps<{ slug: string }>()
const router = useRouter()

const rentals = ref<PublicRental[]>([])
const loading = ref(true)
const rentalId = ref<number | null>(null)
const resourceId = ref<number | null>(null)
const date = ref(toISO(new Date()))
const minutes = ref(60)
const time = ref('')
const slots = ref<Slot[]>([])
const slotsLoading = ref(false)
const step = ref(1)
const accepted = ref(false)
const passCode = ref('')
const passCovered = ref(false)
const marketing = ref(false)
const termsError = ref('')
const form = useForm({ customer_name: '', customer_email: '', customer_phone: '', notes: '' })

onMounted(async () => {
  try {
    rentals.value = await api<PublicRental[]>(`/public/businesses/${props.slug}/rentals`)
  } finally {
    loading.value = false
  }
})

const rental = computed(() => rentals.value.find((r) => r.id === rentalId.value))
const resource = computed(() => rental.value?.resources.find((r) => r.id === resourceId.value))
const durations = computed(() => {
  const r = rental.value
  if (!r) return []
  const list: number[] = []
  for (let m = r.min_minutes; m <= r.max_minutes; m += r.step_minutes) list.push(m)
  return list
})
const price = computed(() => (rental.value?.price_per_hour_huf == null ? null : Math.round((rental.value.price_per_hour_huf * minutes.value) / 60)))
const days = computed(() => Array.from({ length: 14 }, (_, i) => addDays(new Date(), i)))
const dayName = (d: Date) => DAY_SHORT[(d.getDay() + 6) % 7]
const durationText = (m: number) => (m % 60 === 0 ? `${m / 60} óra` : m > 60 ? `${Math.floor(m / 60)} óra ${m % 60} perc` : `${m} perc`)

function chooseRental(r: PublicRental) {
  rentalId.value = r.id
  minutes.value = r.min_minutes
  resourceId.value = r.resources.length === 1 ? r.resources[0]!.id : null
  step.value = 2
}

async function loadSlots() {
  time.value = ''
  slots.value = []
  if (!rentalId.value || !resourceId.value || !date.value) return
  slotsLoading.value = true
  try {
    const params = new URLSearchParams({ service_id: String(rentalId.value), staff_id: String(resourceId.value), date: date.value, duration_minutes: String(minutes.value) })
    slots.value = await api<Slot[]>(`/public/businesses/${props.slug}/slots?${params}`)
  } catch {
    slots.value = []
  } finally {
    slotsLoading.value = false
  }
}
watch([rentalId, resourceId, date, minutes], loadSlots)

async function submit() {
  termsError.value = accepted.value ? '' : 'A foglaláshoz fogadd el az adatkezelési tájékoztatót.'
  if (termsError.value) return
  const v = form.values
  let booked: PublicBooked | undefined
  const ok = await form.submit(async () => {
    booked = await api<PublicBooked>(`/public/businesses/${props.slug}/bookings`, {
      method: 'POST',
      json: {
        service_id: rentalId.value,
        staff_id: resourceId.value,
        date: date.value,
        time: time.value,
        duration_minutes: minutes.value,
        customer_name: v.customer_name,
        customer_email: v.customer_email,
        customer_phone: v.customer_phone || null,
        notes: v.notes || null,
        pass_code: passCode.value.trim() || null,
        marketing_consent: marketing.value,
        embed_host: embedHost(),
      },
    })
  })
  if (!ok || !booked) {
    if (Object.keys(form.errors.value).some((k) => ['time', 'date', 'duration_minutes'].includes(k))) {
      step.value = 2
      await loadSlots()
    }
    return
  }
  if (booked.checkout_url) window.location.href = booked.checkout_url
  else await router.push(`/booking/${props.slug}/confirmation/${booked.manage_token}`)
}
</script>

<template>
  <LoadingSpinner v-if="loading" />

  <section v-else-if="step === 1">
    <h2 class="mb-3 mt-0 font-display text-headline-small font-weight-bold">Mit szeretnél bérelni?</h2>
    <v-card tag="p" v-if="rentals.length === 0" class="text-medium-emphasis pa-6">Jelenleg nincs bérelhető pálya vagy terem.</v-card>
    <ul class="ma-0 d-grid list-none ga-3 pa-0">
      <li v-for="r in rentals" :key="r.id">
        <v-card tag="button" type="button" @click="chooseRental(r)" class="d-flex w-100 cursor-pointer align-center justify-space-between ga-4 pa-4 text-left">
          <span class="d-flex align-center ga-3">
            <span class="sz-12 flex-shrink-0 rounded-pill" :style="{ background: r.color }" />
            <span>
              <b class="d-block">{{ r.name }}</b>
              <span v-if="r.description" class="d-block text-body-medium text-medium-emphasis">{{ r.description }}</span>
              <span class="d-block text-body-medium text-medium-emphasis">{{ r.resources.map((x) => x.name).join(', ') }}</span>
              <span v-if="r.deposit_label" class="d-block text-body-small font-weight-medium text-warning">{{ r.deposit_label }}</span>
            </span>
          </span>
          <span class="flex-shrink-0 text-right text-body-medium"><b>{{ r.price_per_hour_huf === null ? '–' : formatHuf(r.price_per_hour_huf) + ' / óra' }}</b></span>
        </v-card>
      </li>
    </ul>
  </section>

  <section v-else-if="step === 2 && rental">
    <h2 class="mb-4 mt-0 font-display text-headline-small font-weight-bold">{{ rental.name }}</h2>

    <div class="mb-5">
      <h3 class="label">Pálya / terem</h3>
      <div class="d-flex flex-wrap ga-2">
        <button
          v-for="r in rental.resources"
          :key="r.id"
          type="button"
          class="cursor-pointer rounded-lg bw-2 bg-white px-4 py-3 text-body-medium font-weight-medium"
          :class="resourceId === r.id ? 'bc-brand' : 'bc-line'"
          @click="resourceId = r.id"
        >
          <span class="d-flex align-center ga-3">
            <img v-if="r.photo_url" :src="r.photo_url" :alt="r.name" loading="lazy" class="sz-40 flex-shrink-0 rounded-lg obj-cover" />
            <span v-else class="d-inline-block sz-12 flex-shrink-0 rounded-pill" :style="{ background: r.color }" />
            {{ r.name }}
          </span>
        </button>
      </div>
    </div>

    <div class="mb-5">
      <h3 class="label">Időtartam</h3>
      <div class="d-flex flex-wrap ga-2">
        <button
          v-for="m in durations"
          :key="m"
          type="button"
          class="h-10 cursor-pointer rounded-lg px-3 text-body-medium font-weight-medium"
          :class="minutes === m ? 'bc-brand bg-primary text-white' : 'bc-line bg-white'"
          @click="minutes = m"
        >
          {{ durationText(m) }}
        </button>
      </div>
      <p v-if="price !== null" class="mb-0 mt-2 text-body-medium text-medium-emphasis">Végösszeg: <b >{{ formatHuf(price) }}</b></p>
    </div>

    <h3 class="label">Nap</h3>
    <div class="mb-2 d-flex ga-2 overflow-x-auto pb-2">
      <button
        v-for="d in days"
        :key="d.toISOString()"
        type="button"
        class="w-58 flex-shrink-0 cursor-pointer rounded-lg bw-2 bg-white px-2 py-2 text-center"
        :class="date === toISO(d) ? 'bc-brand' : 'bc-line'"
        :aria-pressed="date === toISO(d)"
        @click="date = toISO(d)"
      >
        <span class="d-block text-body-small font-weight-medium text-medium-emphasis">{{ dayName(d) }}</span>
        <span class="d-block text-title-medium font-weight-bold">{{ d.getDate() }}</span>
      </button>
    </div>
    <v-text-field density="compact" type="date" label="Másik nap" v-model="date" :min="toISO(new Date())" aria-label="Másik nap" class="mb-5 w-48 mt-0" />

    <h3 class="label">Kezdés</h3>
    <p v-if="!resourceId" class="text-body-medium text-medium-emphasis">Válassz pályát / termet.</p>
    <LoadingSpinner v-else-if="slotsLoading" size="sm" />
    <p v-else-if="slots.length === 0" class="text-body-medium text-medium-emphasis">Ezen a napon nincs szabad időpont – válassz másik napot vagy rövidebb időtartamot.</p>
    <div v-else class="d-flex flex-wrap ga-2" role="radiogroup" aria-label="Kezdés">
      <button
        v-for="slot in slots"
        :key="slot.time"
        type="button"
        role="radio"
        :aria-checked="time === slot.time"
        :disabled="!slot.available"
        class="h-10 w-68 cursor-pointer rounded-lg px-3 text-body-medium font-weight-medium"
        :class="time === slot.time ? 'bc-brand bg-primary text-white' : 'bc-line bg-white'"
        @click="time = slot.time"
      >
        {{ slot.time }}
      </button>
    </div>

    <div class="mt-6 d-flex ga-3">
      <v-btn variant="outlined" type="button" @click="step = 1">← Vissza</v-btn>
      <v-btn color="primary" type="button" :disabled="!time || !resourceId" @click="step = 3">Tovább →</v-btn>
    </div>
  </section>

  <form v-else-if="step === 3 && rental" novalidate @submit.prevent="submit">
    <h2 class="mb-4 mt-0 font-display text-headline-small font-weight-bold">Add meg az adataidat</h2>
    <v-card class="mb-5 pa-4 text-body-medium">
      <b>{{ rental.name }}</b> · {{ resource?.name }}<br />
      {{ date }} {{ time }} · {{ durationText(minutes) }}{{ price === null ? '' : ' · ' }}<b v-if="price !== null">{{ formatHuf(price) }}</b>
    </v-card>

    <FormMessage :text="form.message.value" />
    <FormMessage v-if="rental.requires_payment && !passCovered" :text="`Ehhez a bérléshez előleg szükséges (${rental.deposit_label}).`" />

    <v-card class="pa-6">
      <v-text-field label="Neved" :error-messages="form.error('customer_name')" id="rname" v-model="form.values.customer_name" autocomplete="name" />
      <v-text-field type="email" label="E-mail címed" :error-messages="form.error('customer_email')" hint="Ide küldjük a visszaigazolást." persistent-hint id="remail" v-model="form.values.customer_email" autocomplete="email" />
      <v-text-field type="tel" label="Telefonszámod" :error-messages="form.error('customer_phone')" hint="opcionális" persistent-hint id="rphone" v-model="form.values.customer_phone" autocomplete="tel" />
      <v-textarea label="Megjegyzés" :error-messages="form.error('notes')" hint="opcionális" persistent-hint id="rnotes" v-model="form.values.notes" class="h-20 py-3" />

      <PassCodeField v-model="passCode" v-model:covered="passCovered" :slug="slug" :service-id="rentalId" :error="form.error('pass_code')" />
      <v-checkbox v-model="marketing" class="mb-3"><template #label><span>Kérek e-mailt az ajánlatokról és akciókról (bármikor leiratkozhatsz).</span></template></v-checkbox>
      <v-checkbox v-model="accepted" class="mb-1"><template #label><span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-weight-medium text-primary">adatkezelési tájékoztatót</a>.</span></template></v-checkbox>
      <p v-if="termsError" class="mb-3 fs-13 font-weight-medium text-error" role="alert">{{ termsError }}</p>

      <div class="mt-4 d-flex ga-3">
        <v-btn variant="outlined" type="button" @click="step = 2">← Vissza</v-btn>
        <v-btn color="primary" type="submit" :disabled="form.busy.value" class="flex-grow-1">{{ form.busy.value ? 'Foglalás…' : 'Bérlés megerősítése' }}</v-btn>
      </div>
    </v-card>
  </form>
</template>
