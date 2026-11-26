<script setup lang="ts">
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { ref } from 'vue'

const form = useForm({ email: '' })
const sent = ref(false)

async function submit() {
  sent.value = false
  const ok = await form.submit(async () => {
    await api('/public/my-bookings/request', { method: 'POST', json: { email: form.values.email.trim() } })
  })
  sent.value = ok
}
</script>

<template>
  <h1 class="mb-2 mt-0 font-display text-[30px] font-extrabold">Foglalásaim</h1>
  <p class="mb-6 mt-0 text-muted">Add meg az e-mail-címedet, amellyel foglaltál, és elküldünk egy linket, ahol az összes foglalásodat látod és kezelheted.</p>

  <form class="card max-w-[520px]" novalidate @submit.prevent="submit">
    <FormMessage v-if="sent" tone="ok" text="Ha ezzel a címmel van foglalásod, elküldtük a linket. Nézd meg a postaládádat (a spam mappát is)." />
    <FormMessage :text="form.message.value" />
    <FormField label="E-mail-cím" for="email" :error="form.error('email')">
      <input id="email" v-model="form.values.email" class="input" type="email" autocomplete="email" placeholder="pelda@email.hu" />
    </FormField>
    <button type="submit" class="btn-primary" :disabled="form.busy.value || !form.values.email.trim()">Link küldése</button>
  </form>
</template>
