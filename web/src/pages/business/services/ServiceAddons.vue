<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
      <RouterLink :to="`/business/${businessId}/services`" class="btn-ghost no-underline">← Szolgáltatások</RouterLink>
      <button type="button" class="btn-primary" @click="startNew"><Plus :size="18" /> Új kiegészítő</button>
    </template>
  </PageHeader>

  <Modal v-if="editingId !== null" width="640px" @close="editingId = null">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-4 mt-0 font-display text-xl font-bold">{{ editingId === 'new' ? 'Új kiegészítő' : 'Kiegészítő szerkesztése' }}</h2>
    <FormMessage :text="form.message.value" />
    <FormField label="Megnevezés" for="a-name" :error="form.error('name')"><input id="a-name" v-model="form.values.name" class="input" /></FormField>
    <FormField label="Leírás" for="a-desc" :error="form.error('description')"><input id="a-desc" v-model="form.values.description" class="input" /></FormField>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField label="Ár (Ft)" for="a-price" :error="form.error('price_huf')"><input id="a-price" v-model.number="form.values.price_huf" class="input" type="number" min="0" step="500" /></FormField>
      <FormField label="Plusz időtartam (perc)" for="a-dur" :error="form.error('duration_minutes')"><input id="a-dur" v-model.number="form.values.duration_minutes" class="input" type="number" min="0" max="480" step="5" /></FormField>
    </div>
    <fieldset class="mb-4 border-0 p-0">
      <legend class="label">Melyik szolgáltatásokhoz választható?</legend>
      <label v-for="s in services" :key="s.id" class="mb-1 flex items-center gap-2 text-sm">
        <input v-model="form.values.service_ids" type="checkbox" :value="s.id" class="size-[18px] accent-brand" /> {{ s.name }}
      </label>
      <p v-if="form.error('service_ids')" class="mt-1 text-[13px] font-semibold text-danger" role="alert">{{ form.error('service_ids') }}</p>
    </fieldset>
    <label class="mb-5 flex items-center gap-2 text-sm"><input v-model="form.values.is_active" type="checkbox" class="size-[18px] accent-brand" /> Aktív</label>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
      <button type="button" class="btn-ghost" @click="editingId = null">Mégse</button>
    </div>
  </form>
  </Modal>

  <LoadingSpinner v-if="loading" />
  <p v-else-if="addons.length === 0" class="card text-muted">Még nincs kiegészítő.</p>
  <ul v-else class="m-0 grid list-none gap-3 p-0">
    <li v-for="a in addons" :key="a.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4" :class="{ 'opacity-60': !a.is_active }">
      <div>
        <b>{{ a.name }}</b> <span class="text-muted">· {{ formatHuf(a.price_huf) }} · +{{ a.duration_minutes }} perc</span>
        <div class="text-sm text-muted">{{ serviceNames(a) }}</div>
      </div>
      <div class="flex gap-3">
        <button type="button" class="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent font-semibold text-brand" @click="startEdit(a)"><Pencil :size="16" /> Szerkesztés</button>
        <button type="button" class="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent font-semibold text-danger" @click="remove(a)"><Trash2 :size="16" /> Törlés</button>
      </div>
    </li>
  </ul>
</template>
