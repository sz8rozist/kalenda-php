<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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
  <form class="w-full max-w-[400px]" novalidate @submit.prevent="submit">
    <h1 class="m-0 font-display text-[32px] font-extrabold">{{ invite ? 'Első jelszó beállítása' : 'Új jelszó beállítása' }}</h1>
    <p class="mb-7 mt-1.5 text-muted">Adj meg egy új jelszót a fiókodhoz.</p>

    <FormMessage v-if="done" tone="ok" :text="done" />
    <FormMessage :text="form.message.value" />
    <!-- A szerver az e-mail mezőhöz köti a token-hibát is -->
    <FormMessage :text="form.error('email')" />

    <FormField label="Új jelszó" for="password" :error="form.error('password')" hint="Legalább 8 karakter.">
      <input id="password" v-model="form.values.password" class="input" type="password" autocomplete="new-password" />
    </FormField>
    <FormField label="Új jelszó újra" for="password_confirmation" :error="form.error('password_confirmation')">
      <input id="password_confirmation" v-model="form.values.password_confirmation" class="input" type="password" autocomplete="new-password" />
    </FormField>

    <button type="submit" class="btn-primary w-full" :disabled="form.busy.value || !!done">
      {{ form.busy.value ? 'Mentés…' : 'Jelszó mentése' }}
    </button>
    <p class="mt-6 text-center text-sm">
      <RouterLink to="/login" class="font-bold text-brand">← Vissza a belépéshez</RouterLink>
    </p>
  </form>
</template>
