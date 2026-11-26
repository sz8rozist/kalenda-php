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
  <form v-else class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage :text="form.message.value" />
    <ImageUpload v-if="editing" v-model="photoUrl" round label="Fotó" :endpoint="`/businesses/${businessId}/booking-page/staff/${staffId}/photo`" hint="A foglalási oldalon jelenik meg. A képet azonnal menti a rendszer." />
    <FormField label="Név" for="name" :error="form.error('name')"><input id="name" v-model="form.values.name" class="input" /></FormField>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField label="E-mail" for="email" :error="form.error('email')" hint="A meghívóhoz kell."><input id="email" v-model="form.values.email" class="input" type="email" /></FormField>
      <FormField label="Telefon" for="phone" :error="form.error('phone')"><input id="phone" v-model="form.values.phone" class="input" type="tel" /></FormField>
    </div>
    <FormField label="Bemutatkozás" for="bio" :error="form.error('bio')" hint="opcionális – a foglalási oldalon jelenik meg">
      <textarea id="bio" v-model="form.values.bio" class="input !h-24 py-3" />
    </FormField>
    <FormField label="Szín a naptárban" for="color" :error="form.error('color')"><ColorField v-model="form.values.color" /></FormField>
    <label class="mb-6 flex items-center gap-2 text-sm"><input v-model="form.values.is_active" type="checkbox" class="size-[18px] accent-brand" /> Aktív (foglalható)</label>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
      <RouterLink :to="`/business/${businessId}/staff`" class="btn-ghost no-underline">Mégse</RouterLink>
    </div>
  </form>
</template>
