<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PassCodeField from '@/components/PassCodeField.vue'
import GroupBooking from '@/components/GroupBooking.vue'
import PassPurchase from '@/components/PassPurchase.vue'
import RentalBooking from '@/components/RentalBooking.vue'
import WaitlistForm from '@/components/WaitlistForm.vue'
import { useForm } from '@/composables/useForm'
import { api, ApiError } from '@/lib/api'
import { bookingBase, embedHost } from '@/lib/embed'
import { addDays, DAY_SHORT, toISO } from '@/lib/dates'
import type { Slot } from '@/types/booking'
import type { PublicAddon, PublicBooked, PublicBusiness, PublicService } from '@/types/public'
import { formatHuf } from '@/types/offering'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

/** Nyilvános foglalás: 1. szolgáltatás (+ kiegészítők), 2. munkatárs és időpont, 3. adatok és összegzés. */
const route = useRoute()
const router = useRouter()
const slug = route.params.slug as string

const business = ref<PublicBusiness | null>(null)
const loadError = ref('')
const step = ref(1)
const serviceId = ref<number | null>(null)
const staffId = ref<number | null>(null)
const addonIds = ref<number[]>([])
const date = ref(toISO(new Date()))
const time = ref('')
const slots = ref<Slot[]>([])
const slotsLoading = ref(false)
const accepted = ref(false)
const passCode = ref('')
const passCovered = ref(false)
const marketing = ref(false)

const form = useForm({ customer_name: '', customer_email: '', customer_phone: '', notes: '' })

// Foglalási módok: egyéni időpont (alap), csoportos alkalmak, pálya- / teremfoglalás.
const mode = ref<'single' | 'group' | 'rental' | 'passes'>('single')
const modeTabs = computed(() =>
  [
    { mode: 'single' as const, label: 'Időpontfoglalás', on: true },
    { mode: 'passes' as const, label: 'Bérletek és utalványok', on: !!business.value?.has_passes },
    { mode: 'group' as const, label: 'Csoportos alkalmak', on: !!business.value?.has_group_sessions },
    { mode: 'rental' as const, label: 'Pálya / terem', on: !!business.value?.has_rentals },
  ].filter((t) => t.on),
)

onMounted(async () => {
  try {
    business.value = await api<PublicBusiness>(`/public/businesses/${slug}`)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.message : 'A foglalási oldal nem érhető el.'
    return
  }
  // Az "Újrafoglalás" link előválasztja ugyanazt a szolgáltatást és munkatársat (?service=&staff=).
  const s = Number(route.query.service)
  const m = Number(route.query.staff)
  if (s && business.value.services.some((x) => x.id === s)) {
    serviceId.value = s
    if (m && business.value.staff.some((x) => x.id === m && x.service_ids.includes(s))) staffId.value = m
    step.value = 2
  }
})

const service = computed<PublicService | undefined>(() => business.value?.services.find((s) => s.id === serviceId.value))
const addons = computed<PublicAddon[]>(() => (serviceId.value ? (business.value?.addons_by_service[String(serviceId.value)] ?? []) : []))
const selectedAddons = computed(() => addons.value.filter((a) => addonIds.value.includes(a.id)))
const staffChoices = computed(() => business.value?.staff.filter((s) => serviceId.value !== null && s.service_ids.includes(serviceId.value)) ?? [])
const totalPrice = computed(() => (service.value?.price_huf ?? 0) + selectedAddons.value.reduce((sum, a) => sum + a.price_huf, 0))
const totalMinutes = computed(() => (service.value?.duration_minutes ?? 0) + selectedAddons.value.reduce((sum, a) => sum + a.duration_minutes, 0))
const needsPayment = computed(() => !!service.value?.requires_payment && !passCovered.value)

const days = computed(() => Array.from({ length: 14 }, (_, i) => addDays(new Date(), i)))

function chooseService(id: number) {
  serviceId.value = id
  addonIds.value = []
  time.value = ''
  const only = business.value?.staff.filter((s) => s.service_ids.includes(id)) ?? []
  staffId.value = business.value?.is_solo || only.length === 1 ? (only[0]?.id ?? null) : null
  step.value = 2
}

async function loadSlots() {
  time.value = ''
  slots.value = []
  if (!serviceId.value || !staffId.value || !date.value) return
  slotsLoading.value = true
  try {
    const params = new URLSearchParams({ service_id: String(serviceId.value), staff_id: String(staffId.value), date: date.value })
    for (const id of addonIds.value) params.append('addon_ids[]', String(id))
    slots.value = await api<Slot[]>(`/public/businesses/${slug}/slots?${params}`)
  } catch {
    slots.value = []
  } finally {
    slotsLoading.value = false
  }
}
watch([serviceId, staffId, date, addonIds], loadSlots, { deep: true })

const dayName = (d: Date) => DAY_SHORT[(d.getDay() + 6) % 7]

const termsError = ref('')
async function submit() {
  termsError.value = accepted.value ? '' : 'A foglaláshoz fogadd el az adatkezelési tájékoztatót.'
  if (termsError.value) return
  const v = form.values
  let booked: PublicBooked | undefined
  const ok = await form.submit(async () => {
    booked = await api<PublicBooked>(`/public/businesses/${slug}/bookings`, {
      method: 'POST',
      json: {
        service_id: serviceId.value,
        staff_id: staffId.value,
        date: date.value,
        time: time.value,
        addon_ids: addonIds.value,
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
    // A hibás mezőhöz tartozó lépésre ugrunk vissza.
    const keys = Object.keys(form.errors.value)
    if (keys.includes('time') || keys.includes('date')) {
      step.value = 2
      await loadSlots()
    }
    return
  }
  if (booked.checkout_url) window.location.href = booked.checkout_url
  else await router.push(`${bookingBase()}/${slug}/confirmation/${booked.manage_token}`)
}
</script>

<template>
  <FormMessage :text="loadError" />
  <LoadingSpinner v-if="!business && !loadError" />

  <template v-if="business">
    <img v-if="business.cover_url" :src="business.cover_url" :alt="business.name" class="mb-4 h-48 w-100 rounded-lg obj-cover" />
    <v-card tag="section" class="mb-6 pa-6">
      <img v-if="business.logo_url" :src="business.logo_url" :alt="business.name" class="mb-3 sz-64 rounded-lg border bc-soft obj-contain" />
      <h1 class="ma-0 font-display fs-30 font-weight-bold">{{ business.name }}</h1>
      <p v-if="business.description" class="mb-0 mt-2 text-medium-emphasis">{{ business.description }}</p>
      <p class="mb-0 mt-2 text-body-medium text-medium-emphasis">{{ [business.address, business.city, business.phone].filter(Boolean).join(' · ') }}</p>
    </v-card>

    <v-card tag="p" v-if="business.extra_info" class="mb-6 pre-line pa-4 text-body-medium text-medium-emphasis">{{ business.extra_info }}</v-card>

    <nav v-if="modeTabs.length > 1" class="mb-6 d-flex ga-1 border-b bc-soft" aria-label="Foglalás típusa">
      <v-btn variant="text" size="small" density="comfortable" color="primary" v-for="tab in modeTabs" :key="tab.mode" type="button" :class="mode === tab.mode ? 'bc-brand text-primary' : 'bc-transparent text-medium-emphasis'" @click="mode = tab.mode" class="mb-npx bb-3 px-4 py-3">
        {{ tab.label }}
      </v-btn>
    </nav>

    <GroupBooking v-if="mode === 'group'" :slug="slug" />
    <RentalBooking v-else-if="mode === 'rental'" :slug="slug" />
    <PassPurchase v-else-if="mode === 'passes'" :slug="slug" :pass-types="business.pass_types" />

    <template v-else>
    <ol class="mb-6 d-flex list-none align-center ga-3 pa-0 text-body-medium font-weight-medium">
      <template v-for="(label, i) in ['Szolgáltatás', 'Időpont', 'Adatok']" :key="label">
        <li class="d-flex align-center ga-2" :class="i + 1 <= step ? 'text-primary' : 'text-medium-emphasis'">
          <span class="d-grid sz-28 pic rounded-pill fs-13 font-weight-bold" :class="i + 1 <= step ? 'bg-primary text-white' : 'bg-line-soft'">{{ i + 1 < step ? '✓' : i + 1 }}</span>
          {{ label }}
        </li>
        <li v-if="i < 2" class="h-2 w-8 bg-line" aria-hidden="true" />
      </template>
    </ol>

    <!-- 1. szolgáltatás -->
    <section v-if="step === 1">
      <h2 class="mb-3 mt-0 font-display text-headline-small font-weight-bold">Válassz szolgáltatást</h2>
      <v-card tag="p" v-if="business.services.length === 0" class="text-medium-emphasis pa-6">Jelenleg nincs online foglalható szolgáltatás.</v-card>
      <ul class="ma-0 d-grid list-none ga-3 pa-0">
        <li v-for="s in business.services" :key="s.id">
          <v-card tag="button" type="button" @click="chooseService(s.id)" class="d-flex w-100 cursor-pointer align-center justify-space-between ga-4 pa-4 text-left">
            <span class="d-flex align-center ga-3">
              <img v-if="s.image_url" :src="s.image_url" :alt="s.name" loading="lazy" class="sz-56 flex-shrink-0 rounded-lg obj-cover" />
              <span v-else class="sz-12 flex-shrink-0 rounded-pill" :style="{ background: s.color }" />
              <span>
                <b class="d-block">{{ s.name }}</b>
                <span v-if="s.description" class="d-block text-body-medium text-medium-emphasis">{{ s.description }}</span>
                <span v-if="s.deposit_label" class="d-block text-body-small font-weight-medium text-warning">{{ s.deposit_label }}</span>
              </span>
            </span>
            <span class="flex-shrink-0 text-right text-body-medium"><b>{{ formatHuf(s.price_huf) }}</b><br /><span class="text-medium-emphasis">{{ s.duration_minutes }} perc</span></span>
          </v-card>
        </li>
      </ul>
    </section>

    <!-- 2. időpont -->
    <section v-else-if="step === 2 && service">
      <h2 class="mb-1 mt-0 font-display text-headline-small font-weight-bold">{{ service.name }}</h2>
      <p class="mb-4 mt-0 text-medium-emphasis">{{ totalMinutes }} perc · {{ formatHuf(totalPrice) }}</p>

      <div v-if="!business.is_solo" class="mb-5">
        <h3 class="label">Szakember</h3>
        <div class="d-flex flex-wrap ga-2">
          <button
            v-for="s in staffChoices"
            :key="s.id"
            type="button"
            class="cursor-pointer rounded-lg bw-2 bg-white px-4 py-3 text-left text-body-medium font-weight-medium"
            :class="staffId === s.id ? 'bc-brand' : 'bc-line'"
            @click="staffId = s.id"
          >
            <span class="d-flex align-center ga-3">
              <img v-if="s.photo_url" :src="s.photo_url" :alt="s.name" loading="lazy" class="sz-40 flex-shrink-0 rounded-pill obj-cover" />
              <span v-else class="d-inline-block sz-12 flex-shrink-0 rounded-pill" :style="{ background: s.color }" />
              <span>{{ s.name }}<span v-if="s.bio" class="d-block text-body-small font-weight-regular text-medium-emphasis">{{ s.bio }}</span></span>
            </span>
          </button>
        </div>
      </div>

      <fieldset v-if="addons.length" class="mb-5 border-0 pa-0">
        <legend class="label">Kiegészítők</legend>
        <v-checkbox v-model="addonIds" :value="a.id" v-for="a in addons" :key="a.id" class="mb-2"><template #label>{{ a.name }} <span class="text-medium-emphasis">· +{{ formatHuf(a.price_huf) }}{{ a.duration_minutes ? ' · +' + a.duration_minutes + ' perc' : '' }}</span></template></v-checkbox>
      </fieldset>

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

      <h3 class="label">Időpont</h3>
      <p v-if="!staffId" class="text-body-medium text-medium-emphasis">Válassz szakembert.</p>
      <LoadingSpinner v-else-if="slotsLoading" size="sm" />
      <template v-else-if="slots.length === 0">
        <p class="text-body-medium text-medium-emphasis">Ezen a napon nincs szabad időpont – válassz másik napot.</p>
        <WaitlistForm v-if="business.has_waitlist" :slug="slug" :service-id="serviceId!" :staff-id="staffId" :date="date" />
      </template>
      <div v-else class="d-flex flex-wrap ga-2" role="radiogroup" aria-label="Időpont">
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
        <v-btn color="primary" type="button" :disabled="!time || !staffId" @click="step = 3">Tovább →</v-btn>
      </div>
    </section>

    <!-- 3. adatok -->
    <form v-else-if="step === 3 && service" novalidate @submit.prevent="submit">
      <h2 class="mb-4 mt-0 font-display text-headline-small font-weight-bold">Add meg az adataidat</h2>
      <v-card class="mb-5 pa-4 text-body-medium">
        <b>{{ service.name }}</b>{{ selectedAddons.length ? ' + ' + selectedAddons.map((a) => a.name).join(', ') : '' }}<br />
        {{ date }} {{ time }} · {{ totalMinutes }} perc · {{ business.staff.find((s) => s.id === staffId)?.name }} · <b>{{ formatHuf(totalPrice) }}</b>
      </v-card>

      <FormMessage :text="form.message.value" />
      <FormMessage v-if="needsPayment" :text="`Ehhez a szolgáltatáshoz előleg szükséges (${service.deposit_label}). ${business.payment_policy.refund_policy_text}`" />

      <v-card class="pa-6">
        <v-text-field label="Neved" :error-messages="form.error('customer_name')" id="cname" v-model="form.values.customer_name" autocomplete="name" />
        <v-text-field type="email" label="E-mail címed" :error-messages="form.error('customer_email')" hint="Ide küldjük a visszaigazolást és a kezelő linket." persistent-hint id="cemail" v-model="form.values.customer_email" autocomplete="email" />
        <v-text-field type="tel" label="Telefonszámod" :error-messages="form.error('customer_phone')" hint="opcionális" persistent-hint id="cphone" v-model="form.values.customer_phone" autocomplete="tel" />
        <v-textarea label="Megjegyzés" :error-messages="form.error('notes')" hint="opcionális" persistent-hint id="notes" v-model="form.values.notes" class="h-20 py-3" />

        <PassCodeField v-model="passCode" v-model:covered="passCovered" :slug="slug" :service-id="serviceId" :error="form.error('pass_code')" />
        <v-checkbox v-model="marketing" class="mb-3"><template #label><span>Kérek e-mailt az ajánlatokról és akciókról (bármikor leiratkozhatsz).</span></template></v-checkbox>
        <v-checkbox v-model="accepted" class="mb-1"><template #label><span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-weight-medium text-primary">adatkezelési tájékoztatót</a>.</span></template></v-checkbox>
        <p v-if="termsError" class="mb-3 fs-13 font-weight-medium text-error" role="alert">{{ termsError }}</p>

        <p class="mb-4 mt-3 text-body-small text-medium-emphasis">
          Lemondás és módosítás a foglalás kezdete előtt {{ business.cancellation_policy.deadline_hours }} órával díjmentes.
        </p>

        <div class="d-flex ga-3">
          <v-btn variant="outlined" type="button" @click="step = 2">← Vissza</v-btn>
          <v-btn color="primary" type="submit" :disabled="form.busy.value" class="flex-grow-1">{{ form.busy.value ? 'Foglalás…' : 'Foglalás megerősítése' }}</v-btn>
        </div>
      </v-card>
    </form>
    </template>
  </template>
</template>
