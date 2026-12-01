<script setup lang="ts">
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
  <h1 class="mb-2 mt-0 font-display fs-30 font-weight-bold">Foglalásaim</h1>
  <p class="mb-6 mt-0 text-medium-emphasis">Add meg az e-mail-címedet, amellyel foglaltál, és elküldünk egy linket, ahol az összes foglalásodat látod és kezelheted.</p>

  <v-card tag="form" novalidate @submit.prevent="submit" class="mw-520 pa-6">
    <FormMessage v-if="sent" tone="ok" text="Ha ezzel a címmel van foglalásod, elküldtük a linket. Nézd meg a postaládádat (a spam mappát is)." />
    <FormMessage :text="form.message.value" />
    <v-text-field type="email" label="E-mail-cím" :error-messages="form.error('email')" id="email" v-model="form.values.email" autocomplete="email" placeholder="pelda@email.hu" />
    <v-btn color="primary" type="submit" :disabled="form.busy.value || !form.values.email.trim()">Link küldése</v-btn>
  </v-card>
</template>
