<script setup lang="ts">
import { useRoute } from 'vue-router'

const route = useRoute()
const tabs = [
  { to: 'edit', label: 'Vállalkozás adatai' },
  { to: 'booking-page', label: 'Foglalási oldal' },
  { to: 'mode', label: 'Üzemmód' },
]
const base = () => `/business/${route.params.businessId}/settings`
</script>

<template>
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Vállalkozás és foglalási oldal</h1>
  <p class="mb-5 mt-1 text-medium-emphasis">Az adataid, az üzemmód és a foglalási oldal beállításai.</p>

  <nav class="mb-5 d-flex ga-1 border-b bc-soft">
    <RouterLink
      v-for="tab in tabs"
      :key="tab.to"
      :to="`${base()}/${tab.to}`"
      class="mb-npx bb-3 bc-transparent px-4 py-3 text-body-medium font-weight-medium text-medium-emphasis text-decoration-none"
      active-class="!border-brand !text-primary"
    >
      {{ tab.label }}
    </RouterLink>
  </nav>

  <div class="mw-640"><RouterView /></div>
</template>
