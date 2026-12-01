<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import ColorField from '@/components/ColorField.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import ImageUpload from '@/components/ImageUpload.vue'
import PageHeader from '@/components/PageHeader.vue'
import ServiceRecipe from '@/components/ServiceRecipe.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { Service } from '@/types/offering'
import { useBusinessStore } from '@/stores/business'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId
const serviceId = route.params.serviceId as string | undefined
const editing = serviceId !== undefined

const form = useForm({
  name: '',
  description: '',
  duration_minutes: 30,
  price_huf: null as number | null,
  color: '#10b981',
  buffer_time_before: 0,
  buffer_time_after: 0,
  is_active: true,
  kind: 'single' as 'single' | 'group' | 'rental',
  max_duration_minutes: null as number | null,
  duration_step_minutes: 30 as number | null,
})
const loading = ref(editing)
const imageUrl = ref<string | null>(null)
const business = useBusinessStore()
const modes = computed(() => ({ group: !!business.current?.group_sessions_enabled, rental: !!business.current?.rentals_enabled }))

onMounted(async () => {
  if (!editing) return
  const s = await api<Service>(`/businesses/${businessId}/services/${serviceId}`)
  imageUrl.value = s.image_url
  Object.assign(form.values, {
    name: s.name,
    description: s.description ?? '',
    duration_minutes: s.duration_minutes,
    price_huf: s.price_huf,
    color: s.color,
    buffer_time_before: s.buffer_time_before,
    buffer_time_after: s.buffer_time_after,
    is_active: s.is_active,
    kind: s.is_group ? 'group' : s.is_rental ? 'rental' : 'single',
    max_duration_minutes: s.max_duration_minutes,
    duration_step_minutes: s.duration_step_minutes ?? 30,
  })
  loading.value = false
})

async function save() {
  const v = form.values
  const { kind, max_duration_minutes, duration_step_minutes, ...rest } = v
  const rental = kind === 'rental'
  const json = {
    ...rest,
    description: v.description || null,
    price_huf: v.price_huf || null,
    is_group: kind === 'group',
    is_rental: rental,
    max_duration_minutes: rental ? max_duration_minutes : null,
    duration_step_minutes: rental ? duration_step_minutes : null,
  }
  const ok = await form.submit(async () => {
    await api(editing ? `/businesses/${businessId}/services/${serviceId}` : `/businesses/${businessId}/services`, { method: editing ? 'PUT' : 'POST', json })
  })
  if (ok) await router.push(`/business/${businessId}/services`)
}
</script>

<template>
  <PageHeader :title="editing ? 'Szolgáltatás szerkesztése' : 'Új szolgáltatás'" />

  <LoadingSpinner v-if="loading" />
  <v-card tag="form" v-else novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage :text="form.message.value" />

    <ImageUpload v-if="editing" v-model="imageUrl" label="Kép" :endpoint="`/businesses/${businessId}/booking-page/services/${serviceId}/image`" hint="A foglalási oldalon jelenik meg. A képet azonnal menti a rendszer." />
    <v-text-field label="Szolgáltatás neve" :error-messages="form.error('name')" id="name" v-model="form.values.name" placeholder="pl. Női hajvágás" />
    <v-select label="Foglalás típusa" :error-messages="form.error('is_group') || form.error('is_rental')" id="kind" :items="[{ title: 'Egyéni időpont', value: 'single' }, { title: 'Csoportos alkalom (előre kiírt időpontokkal)', value: 'group' }, { title: 'Pálya / terem bérlése (óradíjas)', value: 'rental' }]" v-model="form.values.kind" v-if="modes.group || modes.rental || form.values.kind !== 'single'" />
    <v-textarea label="Leírás" :error-messages="form.error('description')" hint="opcionális – a foglalási oldalon jelenik meg" persistent-hint id="description" v-model="form.values.description" class="h-24 py-3" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-text-field type="number" :label="form.values.kind === 'rental' ? 'Legrövidebb bérlés (perc)' : 'Időtartam (perc)'" :error-messages="form.error('duration_minutes')" id="duration" v-model.number="form.values.duration_minutes" min="5" max="480" step="5" />
      <template v-if="form.values.kind === 'rental'">
        <v-text-field type="number" label="Leghosszabb bérlés (perc)" :error-messages="form.error('max_duration_minutes')" id="maxdur" v-model.number="form.values.max_duration_minutes" min="5" max="720" step="5" />
        <v-text-field type="number" label="Lépésköz (perc)" :error-messages="form.error('duration_step_minutes')" hint="pl. 30 → 60, 90, 120 perc" persistent-hint id="step" v-model.number="form.values.duration_step_minutes" min="5" max="240" step="5" />
      </template>
      <v-text-field type="number" :label="form.values.kind === 'rental' ? 'Óradíj (Ft)' : 'Ár (Ft)'" :error-messages="form.error('price_huf')" hint="opcionális" persistent-hint id="price" v-model.number="form.values.price_huf" min="0" step="500" />
      <v-text-field type="number" label="Puffer előtte (perc)" :error-messages="form.error('buffer_time_before')" id="before" v-model.number="form.values.buffer_time_before" min="0" max="120" step="5" />
      <v-text-field type="number" label="Puffer utána (perc)" :error-messages="form.error('buffer_time_after')" id="after" v-model.number="form.values.buffer_time_after" min="0" max="120" step="5" />
    </div>
    <FormField label="Szín a naptárban" for="color" :error="form.error('color')">
      <ColorField v-model="form.values.color" />
    </FormField>
    <v-checkbox v-model="form.values.is_active" label="Aktív (foglalható)" class="mb-6" />

    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
      <v-btn variant="outlined" :to="`/business/${businessId}/services`">Mégse</v-btn>
    </div>
  </v-card>
  <ServiceRecipe v-if="editing && !loading && business.current?.plan_features?.inventory" :business-id="businessId as string" :service-id="serviceId!" />
</template>
