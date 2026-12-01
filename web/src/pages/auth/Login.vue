<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { useAuthStore } from '@/stores/auth'
import { useRoute, useRouter } from 'vue-router'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const form = useForm({ email: '', password: '', remember: false })

async function submit() {
  const ok = await form.submit(() => auth.login({ ...form.values }))
  if (!ok) return
  const redirect = route.query.redirect
  // Csak saját oldalra irányítunk vissza (nyitott átirányítás ellen).
  await router.replace(typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//') ? redirect : auth.homePath)
}
</script>

<template>
  <form class="w-100 mw-400" novalidate @submit.prevent="submit">
    <h1 class="ma-0 font-display fs-32 font-weight-bold">Belépés</h1>
    <p class="mb-7 mt-2 text-medium-emphasis">Üdv újra! Lépj be a fiókodba.</p>

    <FormMessage :text="form.message.value" />

    <v-text-field type="email" label="Email cím" :error-messages="form.error('email')" id="email" v-model="form.values.email" autocomplete="email" placeholder="email@example.com" />
    <v-text-field type="password" label="Jelszó" :error-messages="form.error('password')" id="password" v-model="form.values.password" autocomplete="current-password" />

    <div class="mb-6 d-flex align-center justify-space-between text-body-medium">
      <v-checkbox v-model="form.values.remember" label="Emlékezz rám" />
      <RouterLink to="/forgot-password" class="font-weight-medium text-primary">Elfelejtett jelszó?</RouterLink>
    </div>

    <v-btn color="primary" type="submit" :disabled="form.busy.value" class="w-100">
      {{ form.busy.value ? 'Belépés…' : 'Belépés' }}
    </v-btn>
    <p class="mt-6 text-center text-body-medium text-medium-emphasis">
      Nincs még fiókod? <RouterLink to="/register" class="font-weight-bold text-primary">Regisztráció</RouterLink>
    </p>
  </form>
</template>
