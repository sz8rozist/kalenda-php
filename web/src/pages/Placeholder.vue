<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { useRoute } from 'vue-router'

const route = useRoute()
const auth = useAuthStore()
</script>

<template>
  <main class="grid min-h-screen place-items-center p-6 text-center">
    <div>
      <h1 class="font-display text-3xl font-extrabold">{{ route.meta.title }}</h1>
      <p class="mt-2 text-muted">Ez az oldal hamarosan elkészül.</p>
      <p v-if="auth.user" class="mt-1 text-sm text-muted">Belépve: {{ auth.user.name }} ({{ auth.user.email }})</p>
      <button v-if="auth.user" class="btn-ghost mt-6" @click="auth.logout().then(() => $router.push('/login'))">Kilépés</button>
    </div>
  </main>
</template>
