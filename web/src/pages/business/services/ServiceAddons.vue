<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { formatHuf, type Service, type ServiceAddon } from '@/types/offering'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const addons = ref<ServiceAddon[]>([])
const services = ref<Service[]>([])
const loading = ref(true)
const editingId = ref<number | 'new' | null>(null)

const form = useForm({ name: '', description: '', price_huf: 0, duration_minutes: 0, is_active: true, service_ids: [] as number[] })

async function load() {
  ;[addons.value, services.value] = await Promise.all([
    api<ServiceAddon[]>(`/businesses/${businessId}/service-addons`),
    api<Service[]>(`/businesses/${businessId}/services`),
  ])
  loading.value = false
}
onMounted(load)

function startNew() {
  Object.assign(form.values, { name: '', description: '', price_huf: 0, duration_minutes: 0, is_active: true, service_ids: [] })
  form.errors.value = {}
  editingId.value = 'new'
}

function startEdit(addon: ServiceAddon) {
  Object.assign(form.values, { name: addon.name, description: addon.description ?? '', price_huf: addon.price_huf, duration_minutes: addon.duration_minutes, is_active: addon.is_active, service_ids: [...addon.service_ids] })
  form.errors.value = {}
  editingId.value = addon.id
}

async function save() {
  const json = { ...form.values, description: form.values.description || null }
  const ok = await form.submit(async () => {
    if (editingId.value === 'new') await api(`/businesses/${businessId}/service-addons`, { method: 'POST', json })
    else await api(`/businesses/${businessId}/service-addons/${editingId.value}`, { method: 'PUT', json })
  })
  if (ok) {
    editingId.value = null
    await load()
  }
}

async function remove(addon: ServiceAddon) {
  if (!window.confirm(`Biztosan törlöd: ${addon.name}?`)) return
  await api(`/businesses/${businessId}/service-addons/${addon.id}`, { method: 'DELETE' })
  await load()
}

function serviceNames(addon: ServiceAddon): string {
  return addon.service_ids.map((id) => services.value.find((s) => s.id === id)?.name).filter(Boolean).join(', ')
}
</script>

<template>
  <PageHeader title="Kiegészítők" subtitle="Foglaláskor választható extrák (pl. hajpakolás), amelyek növelik az árat és az időtartamot.">
    <template #actions>
      <v-btn variant="outlined" :to="`/business/${businessId}/services`">← Szolgáltatások</v-btn>
      <v-btn color="primary" type="button" @click="startNew"><Plus :size="18" /> Új kiegészítő</v-btn>
    </template>
  </PageHeader>

  <Modal v-if="editingId !== null" width="640px" @close="editingId = null">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">{{ editingId === 'new' ? 'Új kiegészítő' : 'Kiegészítő szerkesztése' }}</h2>
    <FormMessage :text="form.message.value" />
    <v-text-field label="Megnevezés" :error-messages="form.error('name')" id="a-name" v-model="form.values.name" />
    <v-text-field label="Leírás" :error-messages="form.error('description')" id="a-desc" v-model="form.values.description" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-text-field type="number" label="Ár (Ft)" :error-messages="form.error('price_huf')" id="a-price" v-model.number="form.values.price_huf" min="0" step="500" />
      <v-text-field type="number" label="Plusz időtartam (perc)" :error-messages="form.error('duration_minutes')" id="a-dur" v-model.number="form.values.duration_minutes" min="0" max="480" step="5" />
    </div>
    <fieldset class="mb-4 border-0 pa-0">
      <legend class="text-body-medium font-weight-bold mb-1">Melyik szolgáltatásokhoz választható?</legend>
      <v-checkbox v-model="form.values.service_ids" :value="s.id" v-for="s in services" :key="s.id" class="mb-1"><template #label>{{ s.name }}</template></v-checkbox>
      <p v-if="form.error('service_ids')" class="mt-1 fs-13 font-weight-medium text-error" role="alert">{{ form.error('service_ids') }}</p>
    </fieldset>
    <v-checkbox v-model="form.values.is_active" label="Aktív" class="mb-5" />
    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
      <v-btn variant="outlined" type="button" @click="editingId = null">Mégse</v-btn>
    </div>
  </form>
  </Modal>

  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="addons.length === 0" class="text-medium-emphasis pa-6">Még nincs kiegészítő.</v-card>
  <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
    <v-card tag="li" v-for="a in addons" :key="a.id" :class="{ 'op-60': !a.is_active }" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
      <div>
        <b>{{ a.name }}</b> <span class="text-medium-emphasis">· {{ formatHuf(a.price_huf) }} · +{{ a.duration_minutes }} perc</span>
        <div class="text-body-medium text-medium-emphasis">{{ serviceNames(a) }}</div>
      </div>
      <div class="d-flex ga-3">
        <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="startEdit(a)" class="d-inline-flex align-center ga-1"><Pencil :size="16" /> Szerkesztés</v-btn>
        <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(a)" class="d-inline-flex align-center ga-1"><Trash2 :size="16" /> Törlés</v-btn>
      </div>
    </v-card>
  </ul>
</template>
