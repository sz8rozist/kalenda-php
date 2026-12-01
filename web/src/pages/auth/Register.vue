<script setup lang="ts">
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
  <form class="w-100 mw-400" novalidate @submit.prevent="submit">
    <h1 class="ma-0 font-display fs-32 font-weight-bold">Regisztráció</h1>
    <p class="mb-7 mt-2 text-medium-emphasis">Hozd létre a fiókod, és indítsd el az online foglalást.</p>

    <FormMessage :text="form.message.value" />

    <v-text-field label="Teljes neved" :error-messages="form.error('name')" id="name" v-model="form.values.name" autocomplete="name" />
    <v-text-field type="email" label="Email cím" :error-messages="form.error('email')" id="email" v-model="form.values.email" autocomplete="email" placeholder="email@example.com" />
    <v-text-field type="password" label="Jelszó" :error-messages="form.error('password')" hint="Legalább 8 karakter." persistent-hint id="password" v-model="form.values.password" autocomplete="new-password" />
    <v-text-field type="password" label="Jelszó újra" :error-messages="form.error('password_confirmation')" id="password_confirmation" v-model="form.values.password_confirmation" autocomplete="new-password" />

    <div class="mb-6">
      <v-checkbox v-model="accepted"><template #label><span> Elfogadom az <a href="/aszf" target="_blank" class="font-weight-medium text-primary">ÁSZF</a>-et és az <a href="/adatkezeles" target="_blank" class="font-weight-medium text-primary">adatkezelési tájékoztatót</a>. </span></template></v-checkbox>
      <p v-if="termsError" class="mt-1 fs-13 font-weight-medium text-error" role="alert">{{ termsError }}</p>
    </div>

    <v-btn color="primary" type="submit" :disabled="form.busy.value" class="w-100">
      {{ form.busy.value ? 'Létrehozás…' : 'Fiók létrehozása' }}
    </v-btn>
    <p class="mt-6 text-center text-body-medium text-medium-emphasis">
      Van már fiókod? <RouterLink to="/login" class="font-weight-bold text-primary">Belépés</RouterLink>
    </p>
  </form>
</template>
