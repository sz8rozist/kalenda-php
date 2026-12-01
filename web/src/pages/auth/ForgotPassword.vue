<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { ref } from 'vue'

const form = useForm({ email: '' })
const sent = ref(false)

async function submit() {
  const ok = await form.submit(async () => {
    await api('/auth/forgot-password', { method: 'POST', json: { ...form.values } })
  })
  if (ok) sent.value = true
}
</script>

<template>
  <form class="w-100 mw-400" novalidate @submit.prevent="submit">
    <h1 class="ma-0 font-display fs-32 font-weight-bold">Elfelejtetted a jelszavad?</h1>
    <p class="mb-7 mt-2 text-medium-emphasis">Add meg az email címed, és küldünk egy linket az új jelszó beállításához.</p>

    <FormMessage v-if="sent" tone="ok" text="Elküldtük! Ha van ilyen fiók, a levél pár percen belül megérkezik." />
    <FormMessage :text="form.message.value" />

    <v-text-field type="email" label="Email cím" :error-messages="form.error('email')" id="email" v-model="form.values.email" autocomplete="email" placeholder="email@example.com" />

    <v-btn color="primary" type="submit" :disabled="form.busy.value" class="w-100">
      {{ form.busy.value ? 'Küldés…' : 'Link küldése' }}
    </v-btn>
    <p class="mt-6 text-center text-body-medium">
      <RouterLink to="/login" class="font-weight-bold text-primary">← Vissza a belépéshez</RouterLink>
    </p>
  </form>
</template>
