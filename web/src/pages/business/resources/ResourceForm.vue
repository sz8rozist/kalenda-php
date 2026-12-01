<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import ColorField from '@/components/ColorField.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import ImageUpload from '@/components/ImageUpload.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { Service, Staff } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId
const staffId = route.params.staffId as string | undefined
const editing = staffId !== undefined

const form = useForm({ name: '', bio: '', color: '#10b981', is_active: true })
const rentals = ref<Service[]>([])
const selected = ref<number[]>([])
const loading = ref(true)
const photoUrl = ref<string | null>(null)

onMounted(async () => {
  const services = await api<Service[]>(`/businesses/${businessId}/services`)
  rentals.value = services.filter((s) => s.is_rental)
  if (editing) {
    const r = await api<Staff>(`/businesses/${businessId}/staff/${staffId}`)
    photoUrl.value = r.photo_url
    Object.assign(form.values, { name: r.name, bio: r.bio ?? '', color: r.color, is_active: r.is_active })
    selected.value = r.service_ids.filter((id) => rentals.value.some((s) => s.id === id))
  }
  loading.value = false
})

async function save() {
  const v = form.values
  const ok = await form.submit(async () => {
    const json = { name: v.name, bio: v.bio || null, color: v.color, is_active: v.is_active }
    const saved = editing
      ? await api<Staff>(`/businesses/${businessId}/staff/${staffId}`, { method: 'PUT', json })
      : await api<Staff>(`/businesses/${businessId}/staff`, { method: 'POST', json: { ...json, kind: 'resource' } })
    await api(`/businesses/${businessId}/staff/${saved.id}/services`, { method: 'PUT', json: { service_ids: selected.value } })
  })
  if (ok) await router.push(`/business/${businessId}/resources`)
}
</script>

<template>
  <PageHeader :title="editing ? 'Pálya / terem szerkesztése' : 'Új pálya / terem'" />

  <LoadingSpinner v-if="loading" />
  <v-card tag="form" v-else novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage :text="form.message.value || form.error('service_ids.0')" />
    <ImageUpload v-if="editing" v-model="photoUrl" label="Fotó" :endpoint="`/businesses/${businessId}/booking-page/staff/${staffId}/photo`" hint="A foglalási oldalon jelenik meg. A képet azonnal menti a rendszer." />
    <v-text-field label="Név" :error-messages="form.error('name')" id="name" v-model="form.values.name" placeholder="pl. 1-es pálya" />
    <v-textarea label="Leírás" :error-messages="form.error('bio')" hint="opcionális – a foglalási oldalon jelenik meg" persistent-hint id="bio" v-model="form.values.bio" class="h-24 py-3" />
    <FormField label="Szín a naptárban" for="color" :error="form.error('color')"><ColorField v-model="form.values.color" /></FormField>

    <fieldset class="mb-5 border-0 pa-0">
      <legend class="label">Bérelhető szolgáltatások</legend>
      <p v-if="rentals.length === 0" class="text-body-medium text-medium-emphasis">
        Még nincs bérlés típusú szolgáltatás. Hozz létre egyet a Szolgáltatások között (Pálya / terem bérlése típussal).
      </p>
      <v-checkbox v-model="selected" :value="s.id" v-for="s in rentals" :key="s.id" class="mb-2"><template #label><span class="d-inline-block sz-12 rounded-pill" :style="{ background: s.color }" /> {{ s.name }} <span class="text-medium-emphasis">· {{ s.duration_minutes }}–{{ s.max_duration_minutes ?? s.duration_minutes }} perc</span></template></v-checkbox>
    </fieldset>

    <v-checkbox v-model="form.values.is_active" label="Aktív (foglalható)" class="mb-6" />
    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
      <v-btn variant="outlined" :to="`/business/${businessId}/resources`">Mégse</v-btn>
    </div>
  </v-card>
</template>
