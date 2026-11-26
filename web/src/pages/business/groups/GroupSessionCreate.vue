<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { toISO } from '@/lib/dates'
import type { Service, Staff } from '@/types/offering'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId

const services = ref<Service[]>([])
const staff = ref<Staff[]>([])
const loading = ref(true)
const form = useForm({
  service_id: null as number | null,
  staff_id: null as number | null,
  date: toISO(new Date()),
  time: '18:00',
  capacity: 10,
  price_huf: null as number | null,
  notes: '',
  repeat_weeks: 1,
})

onMounted(async () => {
  const [s, st] = await Promise.all([api<Service[]>(`/businesses/${businessId}/services`), api<Staff[]>(`/businesses/${businessId}/staff`)])
  services.value = s.filter((x) => x.is_group && x.is_active)
  staff.value = st.filter((x) => x.kind === 'person' && x.is_active)
  loading.value = false
})

const service = computed(() => services.value.find((s) => s.id === form.values.service_id))
const staffChoices = computed(() => staff.value.filter((s) => form.values.service_id !== null && s.service_ids.includes(form.values.service_id)))

// Szolgáltatás váltásakor az egyetlen alkalmas oktató előválasztva, az alapár kitöltve.
watch(
  () => form.values.service_id,
  () => {
    form.values.staff_id = staffChoices.value.length === 1 ? staffChoices.value[0]!.id : null
    form.values.price_huf = service.value?.price_huf ?? null
  },
)

async function save() {
  const v = form.values
  const ok = await form.submit(async () => {
    await api(`/businesses/${businessId}/group-sessions`, {
      method: 'POST',
      json: { ...v, price_huf: v.price_huf || null, notes: v.notes || null },
    })
  })
  if (ok) await router.push(`/business/${businessId}/group-sessions`)
}
</script>

<template>
  <PageHeader title="Új csoportos alkalom" />

  <LoadingSpinner v-if="loading" />
  <p v-else-if="services.length === 0" class="card max-w-[640px] text-muted">
    Előbb vegyél fel egy „Csoportos alkalom” típusú szolgáltatást a
    <RouterLink :to="`/business/${businessId}/services/create`" class="font-semibold text-brand">Szolgáltatások</RouterLink> között, és rendeld egy munkatárshoz.
  </p>
  <form v-else class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage :text="form.message.value" />

    <FormField label="Szolgáltatás" for="service" :error="form.error('service_id')">
      <select id="service" v-model="form.values.service_id" class="input">
        <option :value="null" disabled>Válassz…</option>
        <option v-for="s in services" :key="s.id" :value="s.id">{{ s.name }} ({{ s.duration_minutes }} perc)</option>
      </select>
    </FormField>
    <FormField label="Oktató / vezető" for="staff" :error="form.error('staff_id')">
      <select id="staff" v-model="form.values.staff_id" class="input" :disabled="!form.values.service_id">
        <option :value="null" disabled>Válassz…</option>
        <option v-for="s in staffChoices" :key="s.id" :value="s.id">{{ s.name }}</option>
      </select>
    </FormField>

    <div class="grid gap-4 sm:grid-cols-2">
      <FormField label="Nap" for="date" :error="form.error('date')"><input id="date" v-model="form.values.date" class="input" type="date" :min="toISO(new Date())" /></FormField>
      <FormField label="Kezdés" for="time" :error="form.error('time')"><input id="time" v-model="form.values.time" class="input" type="time" step="300" /></FormField>
      <FormField label="Létszám (fő)" for="capacity" :error="form.error('capacity')"><input id="capacity" v-model.number="form.values.capacity" class="input" type="number" min="1" max="500" /></FormField>
      <FormField label="Ár / fő (Ft)" for="price" :error="form.error('price_huf')" hint="üresen a szolgáltatás ára">
        <input id="price" v-model.number="form.values.price_huf" class="input" type="number" min="0" step="500" />
      </FormField>
    </div>
    <FormField label="Ismétlés (hét)" for="repeat" :error="form.error('repeat_weeks')" hint="1 = csak egyszer; több esetén ugyanazon a napon, ugyanekkor, hetente.">
      <input id="repeat" v-model.number="form.values.repeat_weeks" class="input !w-32" type="number" min="1" max="52" />
    </FormField>
    <FormField label="Megjegyzés a jelentkezőknek" for="notes" :error="form.error('notes')" hint="opcionális – a visszaigazoló e-mailben is megjelenik">
      <textarea id="notes" v-model="form.values.notes" class="input !h-24 py-3" />
    </FormField>

    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Kiírás</button>
      <RouterLink :to="`/business/${businessId}/group-sessions`" class="btn-ghost no-underline">Mégse</RouterLink>
    </div>
  </form>
</template>
