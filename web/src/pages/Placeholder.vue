<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { useRoute } from 'vue-router'

const route = useRoute()
const auth = useAuthStore()
</script>

<template>
  <main class="d-grid min-h-screen pic pa-6 text-center">
    <div>
      <h1 class="font-display text-headline-medium font-weight-bold">{{ route.meta.title }}</h1>
      <p class="mt-2 text-medium-emphasis">Ez az oldal hamarosan elkészül.</p>
      <p v-if="auth.user" class="mt-1 text-body-medium text-medium-emphasis">Belépve: {{ auth.user.name }} ({{ auth.user.email }})</p>
      <v-btn variant="outlined" v-if="auth.user" @click="auth.logout().then(() => $router.push('/login'))" class="mt-6">Kilépés</v-btn>
    </div>
  </main>
</template>
