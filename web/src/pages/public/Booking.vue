<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
    <img v-if="business.cover_url" :src="business.cover_url" :alt="business.name" class="mb-4 h-48 w-full rounded-2xl object-cover" />
    <section class="card mb-6">
      <img v-if="business.logo_url" :src="business.logo_url" :alt="business.name" class="mb-3 size-16 rounded-xl border border-line-soft object-contain" />
      <h1 class="m-0 font-display text-[30px] font-extrabold">{{ business.name }}</h1>
      <p v-if="business.description" class="mb-0 mt-2 text-ink-2">{{ business.description }}</p>
      <p class="mb-0 mt-2 text-sm text-muted">{{ [business.address, business.city, business.phone].filter(Boolean).join(' · ') }}</p>
    </section>

    <p v-if="business.extra_info" class="card mb-6 whitespace-pre-line !p-4 text-sm text-ink-2">{{ business.extra_info }}</p>

    <nav v-if="modeTabs.length > 1" class="mb-6 flex gap-1 border-b border-line-soft" aria-label="Foglalás típusa">
      <button
        v-for="tab in modeTabs"
        :key="tab.mode"
        type="button"
        class="-mb-px cursor-pointer border-0 border-b-[3px] bg-transparent px-4 py-2.5 text-sm font-semibold"
        :class="mode === tab.mode ? 'border-brand text-brand' : 'border-transparent text-muted'"
        @click="mode = tab.mode"
      >
        {{ tab.label }}
      </button>
    </nav>

    <GroupBooking v-if="mode === 'group'" :slug="slug" />
    <RentalBooking v-else-if="mode === 'rental'" :slug="slug" />
    <PassPurchase v-else-if="mode === 'passes'" :slug="slug" :pass-types="business.pass_types" />

    <template v-else>
    <ol class="mb-6 flex list-none items-center gap-3 p-0 text-sm font-semibold">
      <template v-for="(label, i) in ['Szolgáltatás', 'Időpont', 'Adatok']" :key="label">
        <li class="flex items-center gap-2" :class="i + 1 <= step ? 'text-brand' : 'text-muted'">
          <span class="grid size-7 place-items-center rounded-full text-[13px] font-bold" :class="i + 1 <= step ? 'bg-brand text-white' : 'bg-line-soft'">{{ i + 1 < step ? '✓' : i + 1 }}</span>
          {{ label }}
        </li>
        <li v-if="i < 2" class="h-0.5 w-8 bg-line" aria-hidden="true" />
      </template>
    </ol>

    <!-- 1. szolgáltatás -->
    <section v-if="step === 1">
      <h2 class="mb-3 mt-0 font-display text-2xl font-bold">Válassz szolgáltatást</h2>
      <p v-if="business.services.length === 0" class="card text-muted">Jelenleg nincs online foglalható szolgáltatás.</p>
      <ul class="m-0 grid list-none gap-3 p-0">
        <li v-for="s in business.services" :key="s.id">
          <button type="button" class="card flex w-full cursor-pointer items-center justify-between gap-4 !p-4 text-left hover:border-brand" @click="chooseService(s.id)">
            <span class="flex items-center gap-3">
              <img v-if="s.image_url" :src="s.image_url" :alt="s.name" loading="lazy" class="size-14 shrink-0 rounded-xl object-cover" />
              <span v-else class="size-3 shrink-0 rounded-full" :style="{ background: s.color }" />
              <span>
                <b class="block">{{ s.name }}</b>
                <span v-if="s.description" class="block text-sm text-muted">{{ s.description }}</span>
                <span v-if="s.deposit_label" class="block text-xs font-semibold text-warn">{{ s.deposit_label }}</span>
              </span>
            </span>
            <span class="shrink-0 text-right text-sm"><b>{{ formatHuf(s.price_huf) }}</b><br /><span class="text-muted">{{ s.duration_minutes }} perc</span></span>
          </button>
        </li>
      </ul>
    </section>

    <!-- 2. időpont -->
    <section v-else-if="step === 2 && service">
      <h2 class="mb-1 mt-0 font-display text-2xl font-bold">{{ service.name }}</h2>
      <p class="mb-4 mt-0 text-muted">{{ totalMinutes }} perc · {{ formatHuf(totalPrice) }}</p>

      <div v-if="!business.is_solo" class="mb-5">
        <h3 class="label">Szakember</h3>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="s in staffChoices"
            :key="s.id"
            type="button"
            class="cursor-pointer rounded-xl border-2 bg-white px-4 py-2.5 text-left text-sm font-semibold"
            :class="staffId === s.id ? 'border-brand' : 'border-line'"
            @click="staffId = s.id"
          >
            <span class="flex items-center gap-2.5">
              <img v-if="s.photo_url" :src="s.photo_url" :alt="s.name" loading="lazy" class="size-10 shrink-0 rounded-full object-cover" />
              <span v-else class="inline-block size-3 shrink-0 rounded-full" :style="{ background: s.color }" />
              <span>{{ s.name }}<span v-if="s.bio" class="block text-xs font-normal text-muted">{{ s.bio }}</span></span>
            </span>
          </button>
        </div>
      </div>

      <fieldset v-if="addons.length" class="mb-5 border-0 p-0">
        <legend class="label">Kiegészítők</legend>
        <label v-for="a in addons" :key="a.id" class="mb-1.5 flex items-center gap-2 text-sm">
          <input v-model="addonIds" type="checkbox" :value="a.id" class="size-[18px] accent-brand" />
          {{ a.name }} <span class="text-muted">· +{{ formatHuf(a.price_huf) }}{{ a.duration_minutes ? ' · +' + a.duration_minutes + ' perc' : '' }}</span>
        </label>
      </fieldset>

      <h3 class="label">Nap</h3>
      <div class="mb-2 flex gap-2 overflow-x-auto pb-2">
        <button
          v-for="d in days"
          :key="d.toISOString()"
          type="button"
          class="min-w-[58px] shrink-0 cursor-pointer rounded-xl border-2 bg-white px-2 py-2 text-center"
          :class="date === toISO(d) ? 'border-brand bg-brand-soft/40' : 'border-line'"
          :aria-pressed="date === toISO(d)"
          @click="date = toISO(d)"
        >
          <span class="block text-xs font-semibold text-muted">{{ dayName(d) }}</span>
          <span class="block text-lg font-extrabold">{{ d.getDate() }}</span>
        </button>
      </div>
      <input v-model="date" type="date" class="input mb-5 !w-48" :min="toISO(new Date())" aria-label="Másik nap" />

      <h3 class="label">Időpont</h3>
      <p v-if="!staffId" class="text-sm text-muted">Válassz szakembert.</p>
      <LoadingSpinner v-else-if="slotsLoading" size="sm" />
      <template v-else-if="slots.length === 0">
        <p class="text-sm text-muted">Ezen a napon nincs szabad időpont – válassz másik napot.</p>
        <WaitlistForm v-if="business.has_waitlist" :slug="slug" :service-id="serviceId!" :staff-id="staffId" :date="date" />
      </template>
      <div v-else class="flex flex-wrap gap-2" role="radiogroup" aria-label="Időpont">
        <button
          v-for="slot in slots"
          :key="slot.time"
          type="button"
          role="radio"
          :aria-checked="time === slot.time"
          :disabled="!slot.available"
          class="h-10 min-w-[68px] cursor-pointer rounded-xl border-[1.5px] px-3 text-sm font-semibold disabled:cursor-not-allowed disabled:bg-surface-2 disabled:text-muted disabled:line-through"
          :class="time === slot.time ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink'"
          @click="time = slot.time"
        >
          {{ slot.time }}
        </button>
      </div>

      <div class="mt-6 flex gap-3">
        <button type="button" class="btn-ghost" @click="step = 1">← Vissza</button>
        <button type="button" class="btn-primary" :disabled="!time || !staffId" @click="step = 3">Tovább →</button>
      </div>
    </section>

    <!-- 3. adatok -->
    <form v-else-if="step === 3 && service" novalidate @submit.prevent="submit">
      <h2 class="mb-4 mt-0 font-display text-2xl font-bold">Add meg az adataidat</h2>
      <div class="card mb-5 !p-4 text-sm">
        <b>{{ service.name }}</b>{{ selectedAddons.length ? ' + ' + selectedAddons.map((a) => a.name).join(', ') : '' }}<br />
        {{ date }} {{ time }} · {{ totalMinutes }} perc · {{ business.staff.find((s) => s.id === staffId)?.name }} · <b>{{ formatHuf(totalPrice) }}</b>
      </div>

      <FormMessage :text="form.message.value" />
      <FormMessage v-if="needsPayment" :text="`Ehhez a szolgáltatáshoz előleg szükséges (${service.deposit_label}). ${business.payment_policy.refund_policy_text}`" />

      <div class="card">
        <FormField label="Neved" for="cname" :error="form.error('customer_name')"><input id="cname" v-model="form.values.customer_name" class="input" autocomplete="name" /></FormField>
        <FormField label="E-mail címed" for="cemail" :error="form.error('customer_email')" hint="Ide küldjük a visszaigazolást és a kezelő linket.">
          <input id="cemail" v-model="form.values.customer_email" class="input" type="email" autocomplete="email" />
        </FormField>
        <FormField label="Telefonszámod" for="cphone" :error="form.error('customer_phone')" hint="opcionális">
          <input id="cphone" v-model="form.values.customer_phone" class="input" type="tel" autocomplete="tel" />
        </FormField>
        <FormField label="Megjegyzés" for="notes" :error="form.error('notes')" hint="opcionális"><textarea id="notes" v-model="form.values.notes" class="input !h-20 py-3" /></FormField>

        <PassCodeField v-model="passCode" v-model:covered="passCovered" :slug="slug" :service-id="serviceId" :error="form.error('pass_code')" />
        <label class="mb-3 flex items-start gap-2 text-sm">
          <input v-model="marketing" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
          <span>Kérek e-mailt az ajánlatokról és akciókról (bármikor leiratkozhatsz).</span>
        </label>
        <label class="mb-1 flex items-start gap-2 text-sm">
          <input v-model="accepted" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
          <span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-semibold text-brand">adatkezelési tájékoztatót</a>.</span>
        </label>
        <p v-if="termsError" class="mb-3 text-[13px] font-semibold text-danger" role="alert">{{ termsError }}</p>

        <p class="mb-4 mt-3 text-xs text-muted">
          Lemondás és módosítás a foglalás kezdete előtt {{ business.cancellation_policy.deadline_hours }} órával díjmentes.
        </p>

        <div class="flex gap-3">
          <button type="button" class="btn-ghost" @click="step = 2">← Vissza</button>
          <button type="submit" class="btn-primary flex-1" :disabled="form.busy.value">{{ form.busy.value ? 'Foglalás…' : 'Foglalás megerősítése' }}</button>
        </div>
      </div>
    </form>
    </template>
  </template>
</template>
