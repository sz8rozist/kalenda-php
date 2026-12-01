<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import ColorField from '@/components/ColorField.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import ImageUpload from '@/components/ImageUpload.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { Staff } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId
const staffId = route.params.staffId as string | undefined
const editing = staffId !== undefined

const form = useForm({ name: '', email: '', phone: '', bio: '', color: '#3b82f6', is_active: true })
const loading = ref(editing)
const photoUrl = ref<string | null>(null)

onMounted(async () => {
  if (!editing) return
  const s = await api<Staff>(`/businesses/${businessId}/staff/${staffId}`)
  photoUrl.value = s.photo_url
  Object.assign(form.values, { name: s.name, email: s.email ?? '', phone: s.phone ?? '', bio: s.bio ?? '', color: s.color, is_active: s.is_active })
  loading.value = false
})

async function save() {
  const v = form.values
  const json = { ...v, email: v.email || null, phone: v.phone || null, bio: v.bio || null }
  const ok = await form.submit(async () => {
    await api(editing ? `/businesses/${businessId}/staff/${staffId}` : `/businesses/${businessId}/staff`, { method: editing ? 'PUT' : 'POST', json })
  })
  if (ok) await router.push(`/business/${businessId}/staff`)
}
</script>

<template>
  <PageHeader :title="editing ? 'Munkatárs szerkesztése' : 'Új munkatárs'" />

  <LoadingSpinner v-if="loading" />
  <v-card tag="form" v-else novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage :text="form.message.value" />
    <ImageUpload v-if="editing" v-model="photoUrl" round label="Fotó" :endpoint="`/businesses/${businessId}/booking-page/staff/${staffId}/photo`" hint="A foglalási oldalon jelenik meg. A képet azonnal menti a rendszer." />
    <v-text-field label="Név" :error-messages="form.error('name')" id="name" v-model="form.values.name" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-text-field type="email" label="E-mail" :error-messages="form.error('email')" hint="A meghívóhoz kell." persistent-hint id="email" v-model="form.values.email" />
      <v-text-field type="tel" label="Telefon" :error-messages="form.error('phone')" id="phone" v-model="form.values.phone" />
    </div>
    <v-textarea label="Bemutatkozás" :error-messages="form.error('bio')" hint="opcionális – a foglalási oldalon jelenik meg" persistent-hint id="bio" v-model="form.values.bio" class="h-24 py-3" />
    <FormField label="Szín a naptárban" for="color" :error="form.error('color')"><ColorField v-model="form.values.color" /></FormField>
    <v-checkbox v-model="form.values.is_active" label="Aktív (foglalható)" class="mb-6" />
    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
      <v-btn variant="outlined" :to="`/business/${businessId}/staff`">Mégse</v-btn>
    </div>
  </v-card>
</template>
