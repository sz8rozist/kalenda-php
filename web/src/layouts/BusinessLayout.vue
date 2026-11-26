<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { useRoute } from 'vue-router'
import { BUSINESS_NAV } from './nav'

const route = useRoute()
const base = () => `/business/${route.params.businessId}`
</script>

<template>
  <div class="flex min-h-screen items-start">
    <aside class="sticky top-0 h-screen w-[250px] shrink-0 overflow-y-auto bg-brand px-3.5 py-5 text-brand-soft">
      <RouterLink :to="`${base()}/dashboard`" class="block px-2.5 pb-4 no-underline"><BrandLogo /></RouterLink>
      <nav>
        <template v-for="group in BUSINESS_NAV" :key="group.title">
          <div class="px-2.5 pb-1.5 pt-3.5 text-[11px] font-bold uppercase tracking-[0.8px] text-brand-light">{{ group.title }}</div>
          <template v-for="item in group.items" :key="item.path">
            <span
              v-if="item.soon"
              class="flex cursor-default items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium opacity-50"
              title="Hamarosan"
            >
              <component :is="item.icon" :size="18" /> {{ item.label }}
            </span>
            <RouterLink
              v-else
              :to="`${base()}/${item.path}`"
              class="flex items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium no-underline"
              active-class="!bg-white !font-bold !text-brand"
            >
              <component :is="item.icon" :size="18" /> {{ item.label }}
            </RouterLink>
          </template>
        </template>
      </nav>
    </aside>
    <main class="min-w-0 flex-1 p-8"><RouterView /></main>
  </div>
</template>
