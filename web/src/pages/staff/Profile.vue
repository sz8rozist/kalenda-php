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

  <form class="card mb-5 max-w-[620px]" novalidate @submit.prevent="save">
    <h2 class="mb-4 mt-0 font-display text-xl font-bold">Munkatársi profil</h2>
    <FormMessage v-if="saved" text="Mentve." tone="ok" />
    <FormMessage :text="profile.message.value" />
    <FormField label="Telefon" for="phone" :error="profile.error('phone')"><input id="phone" v-model="profile.values.phone" class="input" /></FormField>
    <FormField label="Bemutatkozás" for="bio" :error="profile.error('bio')"><textarea id="bio" v-model="profile.values.bio" class="input" rows="3" /></FormField>
    <FormField label="Szín a naptárban" for="color" :error="profile.error('color')"><ColorField v-model="profile.values.color" /></FormField>
    <button type="submit" class="btn-primary" :disabled="profile.busy.value">Mentés</button>
  </form>

  <form class="card max-w-[620px]" novalidate @submit.prevent="savePassword">
    <h2 class="mb-4 mt-0 font-display text-xl font-bold">Jelszó módosítása</h2>
    <FormMessage v-if="passwordSaved" text="A jelszó módosítva." tone="ok" />
    <FormMessage :text="password.message.value" />
    <FormField label="Jelenlegi jelszó" for="cp" :error="password.error('current_password')"><input id="cp" v-model="password.values.current_password" class="input" type="password" autocomplete="current-password" /></FormField>
    <FormField label="Új jelszó" for="np" :error="password.error('password')"><input id="np" v-model="password.values.password" class="input" type="password" autocomplete="new-password" /></FormField>
    <FormField label="Új jelszó újra" for="npc" :error="password.error('password_confirmation')"><input id="npc" v-model="password.values.password_confirmation" class="input" type="password" autocomplete="new-password" /></FormField>
    <button type="submit" class="btn-primary" :disabled="password.busy.value">Jelszó mentése</button>
  </form>
</template>
