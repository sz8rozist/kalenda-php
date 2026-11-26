<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { useAuthStore } from '@/stores/auth'
import { useBusinessStore } from '@/stores/business'
import { LifeBuoy, LogOut, UserRound } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BUSINESS_NAV } from './nav'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const base = computed(() => `/business/${route.params.businessId}`)
const solo = computed(() => auth.user?.business?.is_solo ?? true)

// Csapat módban látszó, illetve a bekapcsolt foglalási módokhoz (csoportos alkalmak, bérlés) kötött menüpontok
const business = useBusinessStore()
const modes = computed(() => ({ group: !!business.current?.group_sessions_enabled, rental: !!business.current?.rentals_enabled }))
const nav = computed(() =>
  BUSINESS_NAV.map((group) => ({
    ...group,
    items: group.items.filter((i) => (!i.teamOnly || !solo.value) && (!i.mode || modes.value[i.mode])),
  })),
)
const trialDaysLeft = computed(() => business.current?.subscription.trial_days_left ?? null)

async function logout() {
  await auth.logout()
  business.clear()
  await router.push('/login')
}
</script>

<template>
  <div class="flex min-h-screen items-start">
    <aside class="sticky top-0 flex h-screen w-[250px] shrink-0 flex-col bg-brand px-3.5 py-5 text-brand-soft">
      <RouterLink :to="`${base}/dashboard`" class="block px-2.5 pb-4 no-underline"><BrandLogo /></RouterLink>

      <nav class="min-h-0 flex-1 overflow-y-auto">
        <template v-for="group in nav" :key="group.title">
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
              :to="`${base}/${item.path}`"
              class="flex items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium no-underline"
              active-class="!bg-white !font-bold !text-brand"
            >
              <component :is="item.icon" :size="18" /> {{ item.label }}
            </RouterLink>
          </template>
        </template>
      </nav>

      <div class="mt-3 border-t border-white/15 pt-3">
        <div class="px-2.5 pb-2">
          <div class="truncate text-sm font-bold text-white">{{ auth.user?.name }}</div>
          <div class="truncate text-xs text-brand-light">{{ auth.user?.business?.name }}</div>
        </div>
        <RouterLink
          :to="`${base}/profile`"
          class="flex items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium no-underline"
          active-class="!bg-white !font-bold !text-brand"
        >
          <UserRound :size="18" /> Fiókbeállítások
        </RouterLink>
        <RouterLink
          :to="`${base}/feedback`"
          class="flex items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium no-underline"
          active-class="!bg-white !font-bold !text-brand"
        >
          <LifeBuoy :size="18" /> Hibabejelentés
        </RouterLink>
        <button type="button" class="flex w-full cursor-pointer items-center gap-2.5 rounded-[10px] border-0 bg-transparent px-2.5 py-[9px] text-left text-sm font-medium text-brand-soft" @click="logout">
          <LogOut :size="18" /> Kilépés
        </button>
      </div>
    </aside>
    <main class="min-w-0 flex-1 p-8">
      <p v-if="trialDaysLeft !== null" class="mb-5 rounded-xl bg-warn-soft px-4 py-3 text-sm font-semibold text-warn">
        Próbaidőszak: még {{ trialDaysLeft }} nap van hátra a teljes funkciókészletből. <RouterLink :to="`${base}/subscription`" class="font-bold text-warn underline">Csomagválasztás</RouterLink>
      </p>
      <RouterView />
    </main>
  </div>
</template>
