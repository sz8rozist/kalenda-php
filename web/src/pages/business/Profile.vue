<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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
  <h1 class="m-0 font-display text-[28px] font-extrabold">Fiókbeállítások</h1>
  <p class="mb-6 mt-1 text-muted">A belépési adataid és a jelszavad.</p>

  <div class="grid max-w-[640px] gap-5">
    <form class="card" novalidate @submit.prevent="saveProfile">
      <h2 class="mb-4 mt-0 font-display text-xl font-bold">Adataid</h2>
      <FormMessage v-if="profileSaved" tone="ok" text="Az adataid mentve." />
      <FormMessage :text="profile.message.value" />
      <FormField label="Név" for="name" :error="profile.error('name')">
        <input id="name" v-model="profile.values.name" class="input" type="text" autocomplete="name" />
      </FormField>
      <FormField label="Email cím" for="email" :error="profile.error('email')" hint="Az email cím módosítása után újra meg kell erősíteni.">
        <input id="email" v-model="profile.values.email" class="input" type="email" autocomplete="email" />
      </FormField>
      <button type="submit" class="btn-primary" :disabled="profile.busy.value">Mentés</button>
    </form>

    <form class="card" novalidate @submit.prevent="savePassword">
      <h2 class="mb-4 mt-0 font-display text-xl font-bold">Jelszó módosítása</h2>
      <FormMessage v-if="passwordSaved" tone="ok" text="A jelszavad megváltozott." />
      <FormMessage :text="password.message.value" />
      <FormField label="Jelenlegi jelszó" for="current_password" :error="password.error('current_password')">
        <input id="current_password" v-model="password.values.current_password" class="input" type="password" autocomplete="current-password" />
      </FormField>
      <FormField label="Új jelszó" for="new_password" :error="password.error('password')" hint="Legalább 8 karakter.">
        <input id="new_password" v-model="password.values.password" class="input" type="password" autocomplete="new-password" />
      </FormField>
      <FormField label="Új jelszó újra" for="password_confirmation" :error="password.error('password_confirmation')">
        <input id="password_confirmation" v-model="password.values.password_confirmation" class="input" type="password" autocomplete="new-password" />
      </FormField>
      <button type="submit" class="btn-primary" :disabled="password.busy.value">Jelszó mentése</button>
    </form>

    <section class="card border-danger/30">
      <h2 class="mb-2 mt-0 font-display text-xl font-bold text-danger">Fiók törlése</h2>
      <p class="mb-4 mt-0 text-sm text-muted">A fiók és a hozzá tartozó adatok végleg törlődnek. Ez nem vonható vissza.</p>
      <button v-if="!confirmingDelete" type="button" class="btn-ghost" @click="confirmingDelete = true">Fiók törlése…</button>
      <form v-else novalidate @submit.prevent="deleteAccount">
        <FormMessage :text="removal.message.value" />
        <FormField label="Jelszavad a megerősítéshez" for="delete_password" :error="removal.error('password')">
          <input id="delete_password" v-model="removal.values.password" class="input" type="password" autocomplete="current-password" />
        </FormField>
        <div class="flex gap-3">
          <button type="submit" class="inline-flex h-12 cursor-pointer items-center rounded-xl bg-danger px-5 font-bold text-white" :disabled="removal.busy.value">
            Végleges törlés
          </button>
          <button type="button" class="btn-ghost" @click="confirmingDelete = false">Mégse</button>
        </div>
      </form>
    </section>
  </div>
</template>
