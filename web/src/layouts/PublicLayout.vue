<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
</script>

<template>
  <div class="min-h-screen bg-page">
    <header class="bg-brand px-4 py-4">
      <div class="mx-auto flex max-w-[860px] items-center justify-between">
        <BrandLogo :size="32" />
        <RouterLink to="/foglalasaim" class="text-sm font-semibold text-brand-soft no-underline hover:text-white">Foglalásaim</RouterLink>
      </div>
    </header>
    <main class="mx-auto max-w-[860px] px-4 py-8"><RouterView /></main>
    <footer class="px-4 pb-8 text-center text-xs text-muted">Az időpontfoglalást a Kalenda működteti. · <RouterLink to="/foglalasaim" class="text-muted">Foglalásaim</RouterLink></footer>
  </div>
</template>
