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
import { type Service, type Staff } from '@/types/offering'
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
    <template #actions><v-btn variant="outlined" :to="`/business/${businessId}/calendar`">← Naptár</v-btn></template>
  </PageHeader>

  <v-card tag="form" novalidate @submit.prevent="save" class="mw-720 pa-6">
    <FormMessage :text="form.message.value" />

    <div class="d-grid ga-4 cols-sm-2">
      <v-select label="Szolgáltatás" :error-messages="form.error('service_id')" id="service" :items="[{ name: 'Válassz…', id: '' }, ...services]" item-title="name" item-value="id" v-model="form.values.service_id" />
      <v-select :label="service?.is_rental ? 'Pálya / terem' : 'Munkatárs'" :error-messages="form.error('staff_id')" id="staff" :items="[{ name: 'Válassz…', id: '' }, ...candidates]" item-title="name" item-value="id" v-model="form.values.staff_id" :disabled="!service" v-if="team || service?.is_rental" />
      <v-text-field type="date" label="Nap" :error-messages="form.error('date')" id="date" v-model="form.values.date" :min="today" />
      <v-select label="Időtartam" :error-messages="form.error('duration_minutes')" id="duration" :items="durations.map((m) => ({ title: `${m} perc`, value: m }))" v-model.number="form.values.duration_minutes" v-if="durations.length > 1" />
    </div>

    <FormField label="Időpont" for="time" :error="form.error('time')">
      <p v-if="!form.values.service_id || !form.values.staff_id" class="ma-0 text-body-medium text-medium-emphasis">Előbb válassz szolgáltatást{{ team ? ' és munkatársat' : '' }}.</p>
      <LoadingSpinner v-else-if="slotsLoading" size="sm" />
      <p v-else-if="slots.length === 0" class="ma-0 text-body-medium text-medium-emphasis">Ezen a napon nincs szabad időpont (zárva, szabadság vagy szabadnap).</p>
      <div v-else class="d-flex flex-wrap ga-2" role="radiogroup" aria-label="Időpont">
        <button
          v-for="slot in slots"
          :key="slot.time"
          type="button"
          role="radio"
          :aria-checked="form.values.time === slot.time"
          :disabled="!slot.available"
          class="h-10 w-68 cursor-pointer rounded-lg px-3 text-body-medium font-weight-medium"
          :class="form.values.time === slot.time ? 'bc-brand bg-primary text-white' : 'bc-line bg-white'"
          @click="form.values.time = slot.time"
        >
          {{ slot.time }}
        </button>
      </div>
    </FormField>

    <fieldset class="mb-4 border-0 pa-0">
      <legend class="label">Ügyfél</legend>
      <v-radio-group v-model="customerMode" inline class="mb-2">
        <v-radio label="Új ügyfél" value="new" />
        <v-radio label="Meglévő ügyfél" value="existing" :disabled="customers.length === 0" />
      </v-radio-group>
      <v-select label="Ügyfél" :error-messages="form.error('customer_id')" id="customer" :items="[{ name: 'Válassz…', id: '' }, ...customers]" item-title="name" item-value="id" v-model="form.values.customer_id" v-if="customerMode === 'existing'" />
      <div v-else class="d-grid ga-4 cols-sm-2">
        <v-text-field label="Név" :error-messages="form.error('customer_name')" id="cname" v-model="form.values.customer_name" />
        <v-text-field type="email" label="E-mail" :error-messages="form.error('customer_email')" id="cemail" v-model="form.values.customer_email" />
        <v-text-field type="tel" label="Telefon" :error-messages="form.error('customer_phone')" id="cphone" v-model="form.values.customer_phone" />
      </div>
    </fieldset>

    <v-textarea label="Megjegyzés" :error-messages="form.error('notes')" id="notes" v-model="form.values.notes" class="h-20 py-3" />
    <v-checkbox v-model="form.values.send_email" class="mb-6"><template #label>Visszaigazoló e-mail küldése az ügyfélnek <span class="text-medium-emphasis">(hamarosan)</span></template></v-checkbox>

    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value || !form.values.time">Foglalás rögzítése</v-btn>
      <v-btn variant="outlined" :to="`/business/${businessId}/calendar`">Mégse</v-btn>
    </div>
  </v-card>
</template>
