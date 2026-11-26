<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
    <h2 class="mb-3 mt-0 font-display text-2xl font-bold">Mit szeretnél bérelni?</h2>
    <p v-if="rentals.length === 0" class="card text-muted">Jelenleg nincs bérelhető pálya vagy terem.</p>
    <ul class="m-0 grid list-none gap-3 p-0">
      <li v-for="r in rentals" :key="r.id">
        <button type="button" class="card flex w-full cursor-pointer items-center justify-between gap-4 !p-4 text-left hover:border-brand" @click="chooseRental(r)">
          <span class="flex items-center gap-3">
            <span class="size-3 shrink-0 rounded-full" :style="{ background: r.color }" />
            <span>
              <b class="block">{{ r.name }}</b>
              <span v-if="r.description" class="block text-sm text-muted">{{ r.description }}</span>
              <span class="block text-sm text-muted">{{ r.resources.map((x) => x.name).join(', ') }}</span>
              <span v-if="r.deposit_label" class="block text-xs font-semibold text-warn">{{ r.deposit_label }}</span>
            </span>
          </span>
          <span class="shrink-0 text-right text-sm"><b>{{ r.price_per_hour_huf === null ? '–' : formatHuf(r.price_per_hour_huf) + ' / óra' }}</b></span>
        </button>
      </li>
    </ul>
  </section>

  <section v-else-if="step === 2 && rental">
    <h2 class="mb-4 mt-0 font-display text-2xl font-bold">{{ rental.name }}</h2>

    <div class="mb-5">
      <h3 class="label">Pálya / terem</h3>
      <div class="flex flex-wrap gap-2">
        <button
          v-for="r in rental.resources"
          :key="r.id"
          type="button"
          class="cursor-pointer rounded-xl border-2 bg-white px-4 py-2.5 text-sm font-semibold"
          :class="resourceId === r.id ? 'border-brand' : 'border-line'"
          @click="resourceId = r.id"
        >
          <span class="flex items-center gap-2.5">
            <img v-if="r.photo_url" :src="r.photo_url" :alt="r.name" loading="lazy" class="size-10 shrink-0 rounded-xl object-cover" />
            <span v-else class="inline-block size-3 shrink-0 rounded-full" :style="{ background: r.color }" />
            {{ r.name }}
          </span>
        </button>
      </div>
    </div>

    <div class="mb-5">
      <h3 class="label">Időtartam</h3>
      <div class="flex flex-wrap gap-2">
        <button
          v-for="m in durations"
          :key="m"
          type="button"
          class="h-10 cursor-pointer rounded-xl border-[1.5px] px-3 text-sm font-semibold"
          :class="minutes === m ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink'"
          @click="minutes = m"
        >
          {{ durationText(m) }}
        </button>
      </div>
      <p v-if="price !== null" class="mb-0 mt-2 text-sm text-muted">Végösszeg: <b class="text-ink">{{ formatHuf(price) }}</b></p>
    </div>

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

    <h3 class="label">Kezdés</h3>
    <p v-if="!resourceId" class="text-sm text-muted">Válassz pályát / termet.</p>
    <LoadingSpinner v-else-if="slotsLoading" size="sm" />
    <p v-else-if="slots.length === 0" class="text-sm text-muted">Ezen a napon nincs szabad időpont – válassz másik napot vagy rövidebb időtartamot.</p>
    <div v-else class="flex flex-wrap gap-2" role="radiogroup" aria-label="Kezdés">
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
      <button type="button" class="btn-primary" :disabled="!time || !resourceId" @click="step = 3">Tovább →</button>
    </div>
  </section>

  <form v-else-if="step === 3 && rental" novalidate @submit.prevent="submit">
    <h2 class="mb-4 mt-0 font-display text-2xl font-bold">Add meg az adataidat</h2>
    <div class="card mb-5 !p-4 text-sm">
      <b>{{ rental.name }}</b> · {{ resource?.name }}<br />
      {{ date }} {{ time }} · {{ durationText(minutes) }}{{ price === null ? '' : ' · ' }}<b v-if="price !== null">{{ formatHuf(price) }}</b>
    </div>

    <FormMessage :text="form.message.value" />
    <FormMessage v-if="rental.requires_payment && !passCovered" :text="`Ehhez a bérléshez előleg szükséges (${rental.deposit_label}).`" />

    <div class="card">
      <FormField label="Neved" for="rname" :error="form.error('customer_name')"><input id="rname" v-model="form.values.customer_name" class="input" autocomplete="name" /></FormField>
      <FormField label="E-mail címed" for="remail" :error="form.error('customer_email')" hint="Ide küldjük a visszaigazolást.">
        <input id="remail" v-model="form.values.customer_email" class="input" type="email" autocomplete="email" />
      </FormField>
      <FormField label="Telefonszámod" for="rphone" :error="form.error('customer_phone')" hint="opcionális"><input id="rphone" v-model="form.values.customer_phone" class="input" type="tel" autocomplete="tel" /></FormField>
      <FormField label="Megjegyzés" for="rnotes" :error="form.error('notes')" hint="opcionális"><textarea id="rnotes" v-model="form.values.notes" class="input !h-20 py-3" /></FormField>

      <PassCodeField v-model="passCode" v-model:covered="passCovered" :slug="slug" :service-id="rentalId" :error="form.error('pass_code')" />
      <label class="mb-3 flex items-start gap-2 text-sm">
        <input v-model="marketing" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
        <span>Kérek e-mailt az ajánlatokról és akciókról (bármikor leiratkozhatsz).</span>
      </label>
      <label class="mb-1 flex items-start gap-2 text-sm">
        <input v-model="accepted" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
        <span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-semibold text-brand">adatkezelési tájékoztatót</a>.</span>
      </label>
      <p v-if="termsError" class="mb-3 text-[13px] font-semibold text-danger" role="alert">{{ termsError }}</p>

      <div class="mt-4 flex gap-3">
        <button type="button" class="btn-ghost" @click="step = 2">← Vissza</button>
        <button type="submit" class="btn-primary flex-1" :disabled="form.busy.value">{{ form.busy.value ? 'Foglalás…' : 'Bérlés megerősítése' }}</button>
      </div>
    </div>
  </form>
</template>
