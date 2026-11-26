<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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
  <form class="w-full max-w-[400px]" novalidate @submit.prevent="submit">
    <h1 class="m-0 font-display text-[32px] font-extrabold">Belépés</h1>
    <p class="mb-7 mt-1.5 text-muted">Üdv újra! Lépj be a fiókodba.</p>

    <FormMessage :text="form.message.value" />

    <FormField label="Email cím" for="email" :error="form.error('email')">
      <input id="email" v-model="form.values.email" class="input" type="email" autocomplete="email" placeholder="email@example.com" />
    </FormField>
    <FormField label="Jelszó" for="password" :error="form.error('password')">
      <input id="password" v-model="form.values.password" class="input" type="password" autocomplete="current-password" />
    </FormField>

    <div class="mb-6 flex items-center justify-between text-sm">
      <label class="flex items-center gap-2">
        <input v-model="form.values.remember" type="checkbox" class="size-[18px] accent-brand" /> Emlékezz rám
      </label>
      <RouterLink to="/forgot-password" class="font-semibold text-brand">Elfelejtett jelszó?</RouterLink>
    </div>

    <button type="submit" class="btn-primary w-full" :disabled="form.busy.value">
      {{ form.busy.value ? 'Belépés…' : 'Belépés' }}
    </button>
    <p class="mt-6 text-center text-sm text-muted">
      Nincs még fiókod? <RouterLink to="/register" class="font-bold text-brand">Regisztráció</RouterLink>
    </p>
  </form>
</template>
