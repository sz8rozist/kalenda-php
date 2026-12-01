<script setup lang="ts">
import ColorField from '@/components/ColorField.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useStaffPortalStore } from '@/stores/staffPortal'
import type { PortalStaff } from '@/types/staffPortal'
import { onMounted, ref } from 'vue'

const portal = useStaffPortalStore()
const profile = useForm({ phone: '', bio: '', color: '#06b6d4' })
const saved = ref(false)

onMounted(async () => {
  const p = await api<PortalStaff>('/staff-portal/profile')
  Object.assign(profile.values, { phone: p.phone ?? '', bio: p.bio ?? '', color: p.color })
})

async function save() {
  saved.value = false
  const v = profile.values
  saved.value = await profile.submit(async () => {
    const p = await api<PortalStaff>('/staff-portal/profile', { method: 'PATCH', json: { phone: v.phone || null, bio: v.bio || null, color: v.color } })
    if (portal.dashboard) portal.dashboard = { ...portal.dashboard, staff: p }
  })
}

const password = useForm({ current_password: '', password: '', password_confirmation: '' })
const passwordSaved = ref(false)
async function savePassword() {
  passwordSaved.value = false
  const ok = await password.submit(async () => {
    await api('/me/password', { method: 'PUT', json: { ...password.values } })
  })
  if (ok) {
    passwordSaved.value = true
    Object.assign(password.values, { current_password: '', password: '', password_confirmation: '' })
  }
}
</script>

<template>
  <PageHeader title="Profilom" subtitle="Az itt megadott adatokat a vállalkozó és az ügyfelek is láthatják." />

  <v-card tag="form" novalidate @submit.prevent="save" class="mb-5 mw-620 pa-6">
    <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Munkatársi profil</h2>
    <FormMessage v-if="saved" text="Mentve." tone="ok" />
    <FormMessage :text="profile.message.value" />
    <v-text-field label="Telefon" :error-messages="profile.error('phone')" id="phone" v-model="profile.values.phone" />
    <v-textarea label="Bemutatkozás" :error-messages="profile.error('bio')" id="bio" v-model="profile.values.bio" rows="3" />
    <FormField label="Szín a naptárban" for="color" :error="profile.error('color')"><ColorField v-model="profile.values.color" /></FormField>
    <v-btn color="primary" type="submit" :disabled="profile.busy.value">Mentés</v-btn>
  </v-card>

  <v-card tag="form" novalidate @submit.prevent="savePassword" class="mw-620 pa-6">
    <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Jelszó módosítása</h2>
    <FormMessage v-if="passwordSaved" text="A jelszó módosítva." tone="ok" />
    <FormMessage :text="password.message.value" />
    <v-text-field type="password" label="Jelenlegi jelszó" :error-messages="password.error('current_password')" id="cp" v-model="password.values.current_password" autocomplete="current-password" />
    <v-text-field type="password" label="Új jelszó" :error-messages="password.error('password')" id="np" v-model="password.values.password" autocomplete="new-password" />
    <v-text-field type="password" label="Új jelszó újra" :error-messages="password.error('password_confirmation')" id="npc" v-model="password.values.password_confirmation" autocomplete="new-password" />
    <v-btn color="primary" type="submit" :disabled="password.busy.value">Jelszó mentése</v-btn>
  </v-card>
</template>
