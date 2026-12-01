<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import type { Me } from '@/types/me'
import { ref } from 'vue'
import { useRouter } from 'vue-router'

const auth = useAuthStore()
const router = useRouter()

const profile = useForm({ name: auth.user?.name ?? '', email: auth.user?.email ?? '' })
const profileSaved = ref(false)
async function saveProfile() {
  profileSaved.value = false
  const ok = await profile.submit(async () => {
    auth.user = await api<Me>('/me', { method: 'PATCH', json: { ...profile.values } })
  })
  profileSaved.value = ok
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

const removal = useForm({ password: '' })
const confirmingDelete = ref(false)
async function deleteAccount() {
  const ok = await removal.submit(async () => {
    await api('/me', { method: 'DELETE', json: { ...removal.values } })
  })
  if (ok) {
    auth.clear()
    await router.replace('/login')
  }
}
</script>

<template>
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Fiókbeállítások</h1>
  <p class="mb-6 mt-1 text-medium-emphasis">A belépési adataid és a jelszavad.</p>

  <div class="d-grid mw-640 ga-5">
    <v-card tag="form" novalidate @submit.prevent="saveProfile" class="pa-6">
      <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Adataid</h2>
      <FormMessage v-if="profileSaved" tone="ok" text="Az adataid mentve." />
      <FormMessage :text="profile.message.value" />
      <v-text-field label="Név" :error-messages="profile.error('name')" id="name" v-model="profile.values.name" autocomplete="name" />
      <v-text-field type="email" label="Email cím" :error-messages="profile.error('email')" hint="Az email cím módosítása után újra meg kell erősíteni." persistent-hint id="email" v-model="profile.values.email" autocomplete="email" />
      <v-btn color="primary" type="submit" :disabled="profile.busy.value">Mentés</v-btn>
    </v-card>

    <v-card tag="form" novalidate @submit.prevent="savePassword" class="pa-6">
      <h2 class="mb-4 mt-0 font-display text-title-large font-weight-bold">Jelszó módosítása</h2>
      <FormMessage v-if="passwordSaved" tone="ok" text="A jelszavad megváltozott." />
      <FormMessage :text="password.message.value" />
      <v-text-field type="password" label="Jelenlegi jelszó" :error-messages="password.error('current_password')" id="current_password" v-model="password.values.current_password" autocomplete="current-password" />
      <v-text-field type="password" label="Új jelszó" :error-messages="password.error('password')" hint="Legalább 8 karakter." persistent-hint id="new_password" v-model="password.values.password" autocomplete="new-password" />
      <v-text-field type="password" label="Új jelszó újra" :error-messages="password.error('password_confirmation')" id="password_confirmation" v-model="password.values.password_confirmation" autocomplete="new-password" />
      <v-btn color="primary" type="submit" :disabled="password.busy.value">Jelszó mentése</v-btn>
    </v-card>

    <v-card tag="section" class="bc-danger-30 pa-6">
      <h2 class="mb-2 mt-0 font-display text-title-large font-weight-bold text-error">Fiók törlése</h2>
      <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">A fiók és a hozzá tartozó adatok végleg törlődnek. Ez nem vonható vissza.</p>
      <v-btn variant="outlined" v-if="!confirmingDelete" type="button" @click="confirmingDelete = true">Fiók törlése…</v-btn>
      <form v-else novalidate @submit.prevent="deleteAccount">
        <FormMessage :text="removal.message.value" />
        <v-text-field type="password" label="Jelszavad a megerősítéshez" :error-messages="removal.error('password')" id="delete_password" v-model="removal.values.password" autocomplete="current-password" />
        <div class="d-flex ga-3">
          <button type="submit" class="d-inline-flex h-12 cursor-pointer align-center rounded-lg bg-error px-5 font-weight-bold text-white" :disabled="removal.busy.value">
            Végleges törlés
          </button>
          <v-btn variant="outlined" type="button" @click="confirmingDelete = false">Mégse</v-btn>
        </div>
      </form>
    </v-card>
  </div>
</template>
