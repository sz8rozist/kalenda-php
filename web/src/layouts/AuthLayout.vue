<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { ArrowLeft } from 'lucide-vue-next'
</script>

<template>
  <div class="d-flex min-h-screen flex-wrap">
    <section class="d-flex auth-left flex-column justify-space-between ga-10 bg-primary pa-14 text-white">
      <BrandLogo :size="44" />
      <div>
        <h2 class="mb-4 font-display fs-40 font-weight-bold">
          Időpontfoglalás és vállalkozásirányítás egy helyen.
        </h2>
        <p class="mw-440 fs-17 text-accent">
          Naptár, ügyfelek, számlázás és online foglalási oldal – magyar vállalkozóknak.
        </p>
      </div>
      <small class="text-accent">© Kalenda</small>
    </section>
    <section class="position-relative d-flex auth-right align-center justify-center pa-6 pt-16 sm-pa-40">
      <RouterLink to="/" class="position-absolute pos-l-24 pos-t-20 d-inline-flex align-center ga-2 text-body-medium font-weight-medium text-primary text-decoration-none pos-sm-l-40 pos-sm-t-32">
        <ArrowLeft :size="16" /> Vissza a kezdőlapra
      </RouterLink>
      <RouterView />
    </section>
  </div>
</template>

<style scoped>
.auth-left { flex: 1 1 420px; gap: 40px; padding: 56px; color: #fff; }
.auth-right { flex: 1 1 480px; }
</style>
