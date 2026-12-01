<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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
  <v-card tag="p" v-else-if="services.length === 0" class="mw-640 text-medium-emphasis pa-6">
    Előbb vegyél fel egy „Csoportos alkalom” típusú szolgáltatást a
    <RouterLink :to="`/business/${businessId}/services/create`" class="font-weight-medium text-primary">Szolgáltatások</RouterLink> között, és rendeld egy munkatárshoz.
  </v-card>
  <v-card tag="form" v-else novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage :text="form.message.value" />

    <v-select label="Szolgáltatás" :error-messages="form.error('service_id')" id="service" :items="[{ name: 'Válassz…', id: null }, ...services]" item-title="name" item-value="id" v-model="form.values.service_id" />
    <v-select label="Oktató / vezető" :error-messages="form.error('staff_id')" id="staff" :items="[{ name: 'Válassz…', id: null }, ...staffChoices]" item-title="name" item-value="id" v-model="form.values.staff_id" :disabled="!form.values.service_id" />

    <div class="d-grid ga-4 cols-sm-2">
      <v-text-field type="date" label="Nap" :error-messages="form.error('date')" id="date" v-model="form.values.date" :min="toISO(new Date())" />
      <v-text-field type="time" label="Kezdés" :error-messages="form.error('time')" id="time" v-model="form.values.time" step="300" />
      <v-text-field type="number" label="Létszám (fő)" :error-messages="form.error('capacity')" id="capacity" v-model.number="form.values.capacity" min="1" max="500" />
      <v-text-field type="number" label="Ár / fő (Ft)" :error-messages="form.error('price_huf')" hint="üresen a szolgáltatás ára" persistent-hint id="price" v-model.number="form.values.price_huf" min="0" step="500" />
    </div>
    <v-text-field type="number" label="Ismétlés (hét)" :error-messages="form.error('repeat_weeks')" hint="1 = csak egyszer; több esetén ugyanazon a napon, ugyanekkor, hetente." persistent-hint id="repeat" v-model.number="form.values.repeat_weeks" min="1" max="52" class="w-32" />
    <v-textarea label="Megjegyzés a jelentkezőknek" :error-messages="form.error('notes')" hint="opcionális – a visszaigazoló e-mailben is megjelenik" persistent-hint id="notes" v-model="form.values.notes" class="h-24 py-3" />

    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Kiírás</v-btn>
      <v-btn variant="outlined" :to="`/business/${businessId}/group-sessions`">Mégse</v-btn>
    </div>
  </v-card>
</template>
