<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()

const email = computed(() => String(route.query.email ?? ''))
// A munkatársi meghívó levele ugyanide mutat (invite=1): ott az első jelszót állítja be.
const invite = computed(() => route.query.invite === '1')

const form = useForm({ password: '', password_confirmation: '' })
const done = ref('')

async function submit() {
  const ok = await form.submit(async () => {
    const res = await api<{ message: string }>('/auth/reset-password', {
      method: 'POST',
      json: { token: route.params.token, email: email.value, ...form.values },
    })
    done.value = res.message
  })
  if (ok) setTimeout(() => router.replace('/login'), 1800)
}
</script>

<template>
  <form class="w-100 mw-400" novalidate @submit.prevent="submit">
    <h1 class="ma-0 font-display fs-32 font-weight-bold">{{ invite ? 'Első jelszó beállítása' : 'Új jelszó beállítása' }}</h1>
    <p class="mb-7 mt-2 text-medium-emphasis">Adj meg egy új jelszót a fiókodhoz.</p>

    <FormMessage v-if="done" tone="ok" :text="done" />
    <FormMessage :text="form.message.value" />
    <!-- A szerver az e-mail mezőhöz köti a token-hibát is -->
    <FormMessage :text="form.error('email')" />

    <v-text-field type="password" label="Új jelszó" :error-messages="form.error('password')" hint="Legalább 8 karakter." persistent-hint id="password" v-model="form.values.password" autocomplete="new-password" />
    <v-text-field type="password" label="Új jelszó újra" :error-messages="form.error('password_confirmation')" id="password_confirmation" v-model="form.values.password_confirmation" autocomplete="new-password" />

    <v-btn color="primary" type="submit" :disabled="form.busy.value || !!done" class="w-100">
      {{ form.busy.value ? 'Mentés…' : 'Jelszó mentése' }}
    </v-btn>
    <p class="mt-6 text-center text-body-medium">
      <RouterLink to="/login" class="font-weight-bold text-primary">← Vissza a belépéshez</RouterLink>
    </p>
  </form>
</template>
