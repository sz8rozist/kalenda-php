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
  <form v-else class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage :text="form.message.value" />

    <ImageUpload v-if="editing" v-model="imageUrl" label="Kép" :endpoint="`/businesses/${businessId}/booking-page/services/${serviceId}/image`" hint="A foglalási oldalon jelenik meg. A képet azonnal menti a rendszer." />
    <FormField label="Szolgáltatás neve" for="name" :error="form.error('name')">
      <input id="name" v-model="form.values.name" class="input" placeholder="pl. Női hajvágás" />
    </FormField>
    <FormField v-if="modes.group || modes.rental || form.values.kind !== 'single'" label="Foglalás típusa" for="kind" :error="form.error('is_group') || form.error('is_rental')">
      <select id="kind" v-model="form.values.kind" class="input">
        <option value="single">Egyéni időpont</option>
        <option v-if="modes.group || form.values.kind === 'group'" value="group">Csoportos alkalom (előre kiírt időpontokkal)</option>
        <option v-if="modes.rental || form.values.kind === 'rental'" value="rental">Pálya / terem bérlése (óradíjas)</option>
      </select>
    </FormField>
    <FormField label="Leírás" for="description" :error="form.error('description')" hint="opcionális – a foglalási oldalon jelenik meg">
      <textarea id="description" v-model="form.values.description" class="input !h-24 py-3" />
    </FormField>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField :label="form.values.kind === 'rental' ? 'Legrövidebb bérlés (perc)' : 'Időtartam (perc)'" for="duration" :error="form.error('duration_minutes')">
        <input id="duration" v-model.number="form.values.duration_minutes" class="input" type="number" min="5" max="480" step="5" />
      </FormField>
      <template v-if="form.values.kind === 'rental'">
        <FormField label="Leghosszabb bérlés (perc)" for="maxdur" :error="form.error('max_duration_minutes')">
          <input id="maxdur" v-model.number="form.values.max_duration_minutes" class="input" type="number" min="5" max="720" step="5" />
        </FormField>
        <FormField label="Lépésköz (perc)" for="step" :error="form.error('duration_step_minutes')" hint="pl. 30 → 60, 90, 120 perc">
          <input id="step" v-model.number="form.values.duration_step_minutes" class="input" type="number" min="5" max="240" step="5" />
        </FormField>
      </template>
      <FormField :label="form.values.kind === 'rental' ? 'Óradíj (Ft)' : 'Ár (Ft)'" for="price" :error="form.error('price_huf')" hint="opcionális">
        <input id="price" v-model.number="form.values.price_huf" class="input" type="number" min="0" step="500" />
      </FormField>
      <FormField label="Puffer előtte (perc)" for="before" :error="form.error('buffer_time_before')">
        <input id="before" v-model.number="form.values.buffer_time_before" class="input" type="number" min="0" max="120" step="5" />
      </FormField>
      <FormField label="Puffer utána (perc)" for="after" :error="form.error('buffer_time_after')">
        <input id="after" v-model.number="form.values.buffer_time_after" class="input" type="number" min="0" max="120" step="5" />
      </FormField>
    </div>
    <FormField label="Szín a naptárban" for="color" :error="form.error('color')">
      <ColorField v-model="form.values.color" />
    </FormField>
    <label class="mb-6 flex items-center gap-2 text-sm">
      <input v-model="form.values.is_active" type="checkbox" class="size-[18px] accent-brand" /> Aktív (foglalható)
    </label>

    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
      <RouterLink :to="`/business/${businessId}/services`" class="btn-ghost no-underline">Mégse</RouterLink>
    </div>
  </form>
  <ServiceRecipe v-if="editing && !loading && business.current?.plan_features?.inventory" :business-id="businessId as string" :service-id="serviceId!" />
</template>
