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
  <form v-else class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage :text="form.message.value || form.error('service_ids.0')" />
    <ImageUpload v-if="editing" v-model="photoUrl" label="Fotó" :endpoint="`/businesses/${businessId}/booking-page/staff/${staffId}/photo`" hint="A foglalási oldalon jelenik meg. A képet azonnal menti a rendszer." />
    <FormField label="Név" for="name" :error="form.error('name')"><input id="name" v-model="form.values.name" class="input" placeholder="pl. 1-es pálya" /></FormField>
    <FormField label="Leírás" for="bio" :error="form.error('bio')" hint="opcionális – a foglalási oldalon jelenik meg">
      <textarea id="bio" v-model="form.values.bio" class="input !h-24 py-3" />
    </FormField>
    <FormField label="Szín a naptárban" for="color" :error="form.error('color')"><ColorField v-model="form.values.color" /></FormField>

    <fieldset class="mb-5 border-0 p-0">
      <legend class="label">Bérelhető szolgáltatások</legend>
      <p v-if="rentals.length === 0" class="text-sm text-muted">
        Még nincs bérlés típusú szolgáltatás. Hozz létre egyet a Szolgáltatások között (Pálya / terem bérlése típussal).
      </p>
      <label v-for="s in rentals" :key="s.id" class="mb-2 flex items-center gap-2.5 text-sm">
        <input v-model="selected" type="checkbox" :value="s.id" class="size-[18px] accent-brand" />
        <span class="inline-block size-3 rounded-full" :style="{ background: s.color }" /> {{ s.name }}
        <span class="text-muted">· {{ s.duration_minutes }}–{{ s.max_duration_minutes ?? s.duration_minutes }} perc</span>
      </label>
    </fieldset>

    <label class="mb-6 flex items-center gap-2 text-sm"><input v-model="form.values.is_active" type="checkbox" class="size-[18px] accent-brand" /> Aktív (foglalható)</label>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
      <RouterLink :to="`/business/${businessId}/resources`" class="btn-ghost no-underline">Mégse</RouterLink>
    </div>
  </form>
</template>
