<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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
  <form class="w-full max-w-[400px]" novalidate @submit.prevent="submit">
    <h1 class="m-0 font-display text-[32px] font-extrabold">Elfelejtetted a jelszavad?</h1>
    <p class="mb-7 mt-1.5 text-muted">Add meg az email címed, és küldünk egy linket az új jelszó beállításához.</p>

    <FormMessage v-if="sent" tone="ok" text="Elküldtük! Ha van ilyen fiók, a levél pár percen belül megérkezik." />
    <FormMessage :text="form.message.value" />

    <FormField label="Email cím" for="email" :error="form.error('email')">
      <input id="email" v-model="form.values.email" class="input" type="email" autocomplete="email" placeholder="email@example.com" />
    </FormField>

    <button type="submit" class="btn-primary w-full" :disabled="form.busy.value">
      {{ form.busy.value ? 'Küldés…' : 'Link küldése' }}
    </button>
    <p class="mt-6 text-center text-sm">
      <RouterLink to="/login" class="font-bold text-brand">← Vissza a belépéshez</RouterLink>
    </p>
  </form>
</template>
