<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { toISO } from '@/lib/dates'
import { useBusinessStore } from '@/stores/business'
import type { Appointment, CustomerOption, Slot } from '@/types/booking'
import { formatHuf, type Service, type Staff } from '@/types/offering'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const business = useBusinessStore()
const businessId = route.params.businessId as string
const today = toISO(new Date())

const services = ref<Service[]>([])
const staff = ref<Staff[]>([])
const customers = ref<CustomerOption[]>([])
const slots = ref<Slot[]>([])
const slotsLoading = ref(false)
const customerMode = ref<'new' | 'existing'>('new')

const form = useForm({
  service_id: '' as number | '',
  staff_id: '' as number | '',
  date: typeof route.query.date === 'string' ? route.query.date : today,
  time: '',
  duration_minutes: null as number | null,
  customer_id: '' as number | '',
  customer_name: '',
  customer_email: '',
  customer_phone: '',
  notes: '',
  send_email: true,
})

const team = computed(() => !business.current?.is_solo)
const service = computed(() => services.value.find((s) => s.id === form.values.service_id))
/** Csak olyan munkatárs / pálya választható, aki a szolgáltatást végzi (a bérlés pályára, a többi személyre megy). */
const candidates = computed(() => staff.value.filter((s) => s.is_active && service.value && s.service_ids.includes(service.value.id) && (service.value.is_rental ? s.kind === 'resource' : s.kind === 'person')))
const durations = computed(() => {
  const s = service.value
  if (!s?.is_rental) return []
  const step = s.duration_step_minutes ?? 30
  const max = s.max_duration_minutes ?? s.duration_minutes
  const list: number[] = []
  for (let m = s.duration_minutes; m <= max; m += step) list.push(m)
  return list
})

onMounted(async () => {
  ;[services.value, staff.value, customers.value] = await Promise.all([
    api<Service[]>(`/businesses/${businessId}/services`),
    api<Staff[]>(`/businesses/${businessId}/staff`),
    api<CustomerOption[]>(`/businesses/${businessId}/appointment-customers`),
  ])
  services.value = services.value.filter((s) => s.is_active && !s.is_group)
})

// Szolgáltatás váltásakor: a munkatárs (szóló módban automatikusan az első) és a bérlés időtartama újra áll be.
watch(
  () => form.values.service_id,
  () => {
    form.values.time = ''
    form.values.duration_minutes = service.value?.is_rental ? service.value.duration_minutes : null
    const only = candidates.value
    form.values.staff_id = !team.value || only.length === 1 ? (only[0]?.id ?? '') : ''
  },
)

async function loadSlots() {
  form.values.time = ''
  slots.value = []
  const v = form.values
  if (!v.service_id || !v.staff_id || !v.date) return
  slotsLoading.value = true
  try {
    const params = new URLSearchParams({ service_id: String(v.service_id), staff_id: String(v.staff_id), date: v.date })
    if (v.duration_minutes) params.set('duration_minutes', String(v.duration_minutes))
    slots.value = await api<Slot[]>(`/businesses/${businessId}/available-slots?${params}`)
  } catch {
    slots.value = []
  } finally {
    slotsLoading.value = false
  }
}
watch(() => [form.values.service_id, form.values.staff_id, form.values.date, form.values.duration_minutes], loadSlots)

async function save() {
  const v = form.values
  const json = {
    service_id: v.service_id || null,
    staff_id: v.staff_id || null,
    date: v.date,
    time: v.time || null,
    duration_minutes: v.duration_minutes,
    notes: v.notes || null,
    send_email: v.send_email,
    ...(customerMode.value === 'existing'
      ? { customer_id: v.customer_id || null }
      : { customer_name: v.customer_name || null, customer_email: v.customer_email || null, customer_phone: v.customer_phone || null }),
  }
  let created: Appointment | undefined
  const ok = await form.submit(async () => {
    created = await api<Appointment>(`/businesses/${businessId}/appointments`, { method: 'POST', json })
  })
  if (ok && created) await router.push(`/business/${businessId}/appointments/${created.id}`)
}
</script>

<template>
  <PageHeader title="Foglalás felvitele" subtitle="Telefonon vagy személyesen kért időpont rögzítése – rögtön megerősített.">
    <template #actions><RouterLink :to="`/business/${businessId}/calendar`" class="btn-ghost no-underline">← Naptár</RouterLink></template>
  </PageHeader>

  <form class="card max-w-[720px]" novalidate @submit.prevent="save">
    <FormMessage :text="form.message.value" />

    <div class="grid gap-4 sm:grid-cols-2">
      <FormField label="Szolgáltatás" for="service" :error="form.error('service_id')">
        <select id="service" v-model="form.values.service_id" class="input">
          <option value="">Válassz…</option>
          <option v-for="s in services" :key="s.id" :value="s.id">{{ s.name }} · {{ s.duration_minutes }} perc{{ s.price_huf ? ' · ' + formatHuf(s.price_huf) : '' }}</option>
        </select>
      </FormField>
      <FormField v-if="team || service?.is_rental" :label="service?.is_rental ? 'Pálya / terem' : 'Munkatárs'" for="staff" :error="form.error('staff_id')">
        <select id="staff" v-model="form.values.staff_id" class="input" :disabled="!service">
          <option value="">Válassz…</option>
          <option v-for="s in candidates" :key="s.id" :value="s.id">{{ s.name }}</option>
        </select>
      </FormField>
      <FormField label="Nap" for="date" :error="form.error('date')">
        <input id="date" v-model="form.values.date" class="input" type="date" :min="today" />
      </FormField>
      <FormField v-if="durations.length > 1" label="Időtartam" for="duration" :error="form.error('duration_minutes')">
        <select id="duration" v-model.number="form.values.duration_minutes" class="input"><option v-for="m in durations" :key="m" :value="m">{{ m }} perc</option></select>
      </FormField>
    </div>

    <FormField label="Időpont" for="time" :error="form.error('time')">
      <p v-if="!form.values.service_id || !form.values.staff_id" class="m-0 text-sm text-muted">Előbb válassz szolgáltatást{{ team ? ' és munkatársat' : '' }}.</p>
      <LoadingSpinner v-else-if="slotsLoading" size="sm" />
      <p v-else-if="slots.length === 0" class="m-0 text-sm text-muted">Ezen a napon nincs szabad időpont (zárva, szabadság vagy szabadnap).</p>
      <div v-else class="flex flex-wrap gap-2" role="radiogroup" aria-label="Időpont">
        <button
          v-for="slot in slots"
          :key="slot.time"
          type="button"
          role="radio"
          :aria-checked="form.values.time === slot.time"
          :disabled="!slot.available"
          class="h-10 min-w-[68px] cursor-pointer rounded-xl border-[1.5px] px-3 text-sm font-semibold disabled:cursor-not-allowed disabled:bg-surface-2 disabled:text-muted disabled:line-through"
          :class="form.values.time === slot.time ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink'"
          @click="form.values.time = slot.time"
        >
          {{ slot.time }}
        </button>
      </div>
    </FormField>

    <fieldset class="mb-4 border-0 p-0">
      <legend class="label">Ügyfél</legend>
      <div class="mb-3 flex gap-4 text-sm">
        <label class="flex items-center gap-2"><input v-model="customerMode" type="radio" value="new" class="accent-brand" /> Új ügyfél</label>
        <label class="flex items-center gap-2"><input v-model="customerMode" type="radio" value="existing" class="accent-brand" :disabled="customers.length === 0" /> Meglévő ügyfél</label>
      </div>
      <FormField v-if="customerMode === 'existing'" label="Ügyfél" for="customer" :error="form.error('customer_id')">
        <select id="customer" v-model="form.values.customer_id" class="input">
          <option value="">Válassz…</option>
          <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}{{ c.email ? ' · ' + c.email : '' }}</option>
        </select>
      </FormField>
      <div v-else class="grid gap-4 sm:grid-cols-2">
        <FormField label="Név" for="cname" :error="form.error('customer_name')"><input id="cname" v-model="form.values.customer_name" class="input" /></FormField>
        <FormField label="E-mail" for="cemail" :error="form.error('customer_email')"><input id="cemail" v-model="form.values.customer_email" class="input" type="email" /></FormField>
        <FormField label="Telefon" for="cphone" :error="form.error('customer_phone')"><input id="cphone" v-model="form.values.customer_phone" class="input" type="tel" /></FormField>
      </div>
    </fieldset>

    <FormField label="Megjegyzés" for="notes" :error="form.error('notes')"><textarea id="notes" v-model="form.values.notes" class="input !h-20 py-3" /></FormField>
    <label class="mb-6 flex items-center gap-2 text-sm"><input v-model="form.values.send_email" type="checkbox" class="size-[18px] accent-brand" /> Visszaigazoló e-mail küldése az ügyfélnek <span class="text-muted">(hamarosan)</span></label>

    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value || !form.values.time">Foglalás rögzítése</button>
      <RouterLink :to="`/business/${businessId}/calendar`" class="btn-ghost no-underline">Mégse</RouterLink>
    </div>
  </form>
</template>
