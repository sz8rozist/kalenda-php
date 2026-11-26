<script setup lang="ts">
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { useAuthStore } from '@/stores/auth'
import { ref } from 'vue'
import { useRouter } from 'vue-router'

const auth = useAuthStore()
const router = useRouter()

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' })
const accepted = ref(false)
const termsError = ref('')

async function submit() {
  termsError.value = accepted.value ? '' : 'Az ÁSZF és az adatkezelési tájékoztató elfogadása kötelező.'
  if (termsError.value) return
  const ok = await form.submit(() => auth.register({ ...form.values }))
  if (ok) await router.replace(auth.homePath)
}
</script>

<template>
  <form class="w-full max-w-[400px]" novalidate @submit.prevent="submit">
    <h1 class="m-0 font-display text-[32px] font-extrabold">Regisztráció</h1>
    <p class="mb-7 mt-1.5 text-muted">Hozd létre a fiókod, és indítsd el az online foglalást.</p>

    <FormMessage :text="form.message.value" />

    <FormField label="Teljes neved" for="name" :error="form.error('name')">
      <input id="name" v-model="form.values.name" class="input" type="text" autocomplete="name" />
    </FormField>
    <FormField label="Email cím" for="email" :error="form.error('email')">
      <input id="email" v-model="form.values.email" class="input" type="email" autocomplete="email" placeholder="email@example.com" />
    </FormField>
    <FormField label="Jelszó" for="password" :error="form.error('password')" hint="Legalább 8 karakter.">
      <input id="password" v-model="form.values.password" class="input" type="password" autocomplete="new-password" />
    </FormField>
    <FormField label="Jelszó újra" for="password_confirmation" :error="form.error('password_confirmation')">
      <input id="password_confirmation" v-model="form.values.password_confirmation" class="input" type="password" autocomplete="new-password" />
    </FormField>

    <div class="mb-6">
      <label class="flex items-start gap-2 text-sm">
        <input v-model="accepted" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
        <span>
          Elfogadom az <a href="/aszf" target="_blank" class="font-semibold text-brand">ÁSZF</a>-et és az
          <a href="/adatkezeles" target="_blank" class="font-semibold text-brand">adatkezelési tájékoztatót</a>.
        </span>
      </label>
      <p v-if="termsError" class="mt-1 text-[13px] font-semibold text-danger" role="alert">{{ termsError }}</p>
    </div>

    <button type="submit" class="btn-primary w-full" :disabled="form.busy.value">
      {{ form.busy.value ? 'Létrehozás…' : 'Fiók létrehozása' }}
    </button>
    <p class="mt-6 text-center text-sm text-muted">
      Van már fiókod? <RouterLink to="/login" class="font-bold text-brand">Belépés</RouterLink>
    </p>
  </form>
</template>
