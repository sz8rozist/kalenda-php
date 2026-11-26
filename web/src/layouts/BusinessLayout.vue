<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { useAuthStore } from '@/stores/auth'
import { useBusinessStore } from '@/stores/business'
import { LifeBuoy, LogOut, Star, UserRound } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BUSINESS_NAV, type NavItem } from './nav'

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
// A felhasználó aktuális csomagja a oldalsáv alján (kattintásra az Előfizetés oldalra visz)
const planLabel = computed(() => {
  const sub = business.current?.subscription
  if (!sub) return null
  if (sub.plan === 'trial') return sub.trial_days_left !== null ? `Próbaidő · ${sub.trial_days_left} nap` : 'Próbaidő'
  if (sub.plan === 'basic') return 'Basic csomag'
  if (sub.plan === 'professional') return 'Professional csomag'
  return 'Nincs aktív csomag'
})
const planWarn = computed(() => ['expired', 'none'].includes(business.current?.subscription.plan ?? '') || business.current?.subscription.locked === true)
// Tiltott menüpont: a csomag nem tartalmazza a funkciót, vagy az online fizetés ki van kapcsolva
function lockReason(item: NavItem): string | null {
  const b = business.current
  if (!b) return null
  if (item.feature && !b.plan_features?.[item.feature]) return 'Ez a funkció nem érhető el a csomagodban'
  if (item.online && !b.payments.online_payments_enabled) return 'Az online fizetés ki van kapcsolva'
  return null
}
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
              v-if="item.soon || lockReason(item)"
              class="flex cursor-not-allowed items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium opacity-50"
              :title="item.soon ? 'Hamarosan' : lockReason(item)!"
              aria-disabled="true"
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
          <RouterLink
            v-if="planLabel"
            :to="`${base}/subscription`"
            class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold no-underline"
            :class="planWarn ? 'bg-warn-soft text-warn' : 'bg-white/15 text-white'"
            title="Előfizetés és csomag"
          >
            <Star :size="12" /> {{ planLabel }}
          </RouterLink>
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
