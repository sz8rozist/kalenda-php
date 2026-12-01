<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
</script>

<template>
  <div class="min-h-screen bg-background">
    <header class="bg-primary px-4 py-4">
      <div class="mx-auto d-flex mw-860 align-center justify-space-between">
        <BrandLogo :size="32" />
        <RouterLink to="/foglalasaim" class="text-body-medium font-weight-medium text-decoration-none">Foglalásaim</RouterLink>
      </div>
    </header>
    <main class="mx-auto mw-860 px-4 py-8"><RouterView /></main>
    <footer class="px-4 pb-8 text-center text-body-small text-medium-emphasis">Az időpontfoglalást a Kalenda működteti. · <RouterLink to="/foglalasaim" class="text-medium-emphasis">Foglalásaim</RouterLink></footer>
  </div>
</template>
