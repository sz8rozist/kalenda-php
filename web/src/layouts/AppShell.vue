<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { LogOut, Menu } from 'lucide-vue-next'
import type { Component } from 'vue'
import { ref, watch } from 'vue'
import { useDisplay } from 'vuetify'

// Közös oldalsávos keret (vállalkozó, munkatárs, admin): Vuetify navigációs fiók + mobilon felső sáv hamburgerrel.
export interface ShellItem {
  label: string
  to: string
  icon: Component
  /** Csak az pontosan egyező útvonalon aktív. */
  exact?: boolean
  /** Ha meg van adva, a menüpont tiltott, és ez a magyarázata. */
  reason?: string | null
}
export interface ShellGroup {
  title?: string
  items: ShellItem[]
}

defineProps<{ home: string; groups: ShellGroup[]; subtitle?: string; userName?: string; userSub?: string; footerItems?: ShellItem[] }>()
const emit = defineEmits<{ logout: [] }>()

const { mdAndUp } = useDisplay()
// Asztali nézetben állandóan nyitott; mobilon alapból zárt, a hamburger nyitja
const drawer = ref(mdAndUp.value)
watch(mdAndUp, (wide) => (drawer.value = wide))
</script>

<template>
  <v-navigation-drawer v-model="drawer" :permanent="mdAndUp" :temporary="!mdAndUp" color="primary" width="256" class="shell-drawer">
    <div class="px-4 pt-5 pb-2">
      <RouterLink :to="home" class="text-decoration-none d-block"><BrandLogo /></RouterLink>
      <div v-if="subtitle" class="text-label-small text-uppercase text-accent mt-2" style="opacity: 0.8">{{ subtitle }}</div>
    </div>

    <v-list nav density="compact" bg-color="transparent" class="px-2">
      <template v-for="(group, gi) in groups" :key="gi">
        <v-list-subheader v-if="group.title" class="shell-subheader">{{ group.title }}</v-list-subheader>
        <template v-for="item in group.items" :key="item.to">
          <div v-if="item.reason" :title="item.reason" class="shell-locked">
            <v-list-item rounded="lg" disabled>
              <template #prepend><component :is="item.icon" :size="18" class="mr-3" /></template>
              <v-list-item-title class="text-body-medium">{{ item.label }}</v-list-item-title>
            </v-list-item>
          </div>
          <v-list-item v-else :to="item.to" :exact="item.exact" rounded="lg" active-class="shell-active" @click="!mdAndUp && (drawer = false)">
            <template #prepend><component :is="item.icon" :size="18" class="mr-3" /></template>
            <v-list-item-title class="text-body-medium">{{ item.label }}</v-list-item-title>
          </v-list-item>
        </template>
      </template>
    </v-list>

    <template #append>
      <v-divider class="border-opacity-25" />
      <div class="px-4 pt-3 pb-1">
        <div class="text-body-medium font-weight-bold text-truncate">{{ userName }}</div>
        <div v-if="userSub" class="text-body-small text-truncate" style="opacity: 0.8">{{ userSub }}</div>
        <slot name="user-extra" />
      </div>
      <v-list nav density="compact" bg-color="transparent" class="px-2 pb-3">
        <v-list-item v-for="item in footerItems" :key="item.to" :to="item.to" rounded="lg" active-class="shell-active">
          <template #prepend><component :is="item.icon" :size="18" class="mr-3" /></template>
          <v-list-item-title class="text-body-medium">{{ item.label }}</v-list-item-title>
        </v-list-item>
        <v-list-item rounded="lg" @click="emit('logout')">
          <template #prepend><LogOut :size="18" class="mr-3" /></template>
          <v-list-item-title class="text-body-medium">Kilépés</v-list-item-title>
        </v-list-item>
      </v-list>
    </template>
  </v-navigation-drawer>

  <v-app-bar v-if="!mdAndUp" color="primary" flat density="comfortable">
    <v-btn icon variant="text" aria-label="Menü" @click="drawer = !drawer"><Menu :size="22" /></v-btn>
    <RouterLink :to="home" class="text-decoration-none"><BrandLogo :size="30" /></RouterLink>
  </v-app-bar>

  <v-main>
    <v-container fluid class="pa-4 pa-md-8">
      <slot name="top" />
      <slot />
    </v-container>
  </v-main>
</template>

<style scoped>
.shell-subheader {
  color: rgb(var(--v-theme-accent)) !important;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.8px;
  text-transform: uppercase;
  min-height: 32px;
}
.shell-locked { opacity: 0.5; cursor: not-allowed; }
:deep(.shell-active) {
  background: #fff !important;
  color: rgb(var(--v-theme-primary)) !important;
  font-weight: 700;
}
:deep(.shell-active .v-list-item__overlay) { opacity: 0 !important; }
</style>
