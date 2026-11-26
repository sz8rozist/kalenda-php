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
  <h1 class="m-0 font-display text-[28px] font-extrabold">Vállalkozás és foglalási oldal</h1>
  <p class="mb-5 mt-1 text-muted">Az adataid, az üzemmód és a foglalási oldal beállításai.</p>

  <nav class="mb-5 flex gap-1 border-b border-line-soft">
    <RouterLink
      v-for="tab in tabs"
      :key="tab.to"
      :to="`${base()}/${tab.to}`"
      class="-mb-px border-b-[3px] border-transparent px-4 py-2.5 text-sm font-semibold text-muted no-underline"
      active-class="!border-brand !text-brand"
    >
      {{ tab.label }}
    </RouterLink>
  </nav>

  <div class="max-w-[640px]"><RouterView /></div>
</template>
