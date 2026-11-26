<script setup lang="ts">
import { ref } from 'vue'

const email = ref('')
const password = ref('')
const remember = ref(false)

function submit() {
  // TODO: 1. fázis – POST /api/v1/login, majd a /me betöltése
}
</script>

<template>
  <form class="w-full max-w-[400px]" @submit.prevent="submit">
    <h1 class="m-0 font-display text-[32px] font-extrabold">Belépés</h1>
    <p class="mb-7 mt-1.5 text-muted">Üdv újra! Lépj be a fiókodba.</p>

    <div class="mb-4">
      <label class="label" for="email">Email cím</label>
      <input id="email" v-model="email" class="input" type="email" autocomplete="email" placeholder="email@example.com" />
    </div>
    <div class="mb-2">
      <label class="label" for="password">Jelszó</label>
      <input id="password" v-model="password" class="input" type="password" autocomplete="current-password" />
    </div>
    <div class="mb-6 flex items-center justify-between text-sm">
      <label class="flex items-center gap-2">
        <input v-model="remember" type="checkbox" class="size-[18px] accent-brand" /> Emlékezz rám
      </label>
      <RouterLink to="/forgot-password" class="font-semibold text-brand">Elfelejtett jelszó?</RouterLink>
    </div>
    <button type="submit" class="btn-primary w-full">Belépés</button>
    <p class="mt-6 text-center text-sm text-muted">
      Nincs még fiókod? <RouterLink to="/register" class="font-bold text-brand">Regisztráció</RouterLink>
    </p>
  </form>
</template>
