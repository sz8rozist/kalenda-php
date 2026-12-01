<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { useBusinessStore } from '@/stores/business'
import { LifeBuoy, Star, UserRound } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppShell, { type ShellGroup, type ShellItem } from './AppShell.vue'
import { BUSINESS_NAV, type NavItem } from './nav'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const business = useBusinessStore()

const base = computed(() => `/business/${route.params.businessId}`)
const solo = computed(() => auth.user?.business?.is_solo ?? true)

// Csapat módban látszó, illetve a bekapcsolt foglalási módokhoz (csoportos alkalmak, bérlés) kötött menüpontok
const modes = computed(() => ({ group: !!business.current?.group_sessions_enabled, rental: !!business.current?.rentals_enabled }))

// Tiltott menüpont: a csomag nem tartalmazza a funkciót, vagy az online fizetés ki van kapcsolva
function lockReason(item: NavItem): string | null {
  if (item.soon) return 'Hamarosan'
  const b = business.current
  if (!b) return null
  if (item.feature && !b.plan_features?.[item.feature]) return 'Ez a funkció nem érhető el a csomagodban'
  if (item.online && !b.payments.online_payments_enabled) return 'Az online fizetés ki van kapcsolva'
  return null
}

const groups = computed<ShellGroup[]>(() =>
  BUSINESS_NAV.map((group) => ({
    title: group.title,
    items: group.items
      .filter((i) => (!i.teamOnly || !solo.value) && (!i.mode || modes.value[i.mode]))
      .map<ShellItem>((i) => ({ label: i.label, to: `${base.value}/${i.path}`, icon: i.icon, exact: i.exact, reason: lockReason(i) })),
  })),
)
const footerItems = computed<ShellItem[]>(() => [
  { label: 'Fiókbeállítások', to: `${base.value}/profile`, icon: UserRound },
  { label: 'Hibabejelentés', to: `${base.value}/feedback`, icon: LifeBuoy },
])

// A felhasználó aktuális csomagja az oldalsáv alján (kattintásra az Előfizetés oldalra visz)
const planLabel = computed(() => {
  const sub = business.current?.subscription
  if (!sub) return null
  if (sub.plan === 'trial') return sub.trial_days_left !== null ? `Próbaidő · ${sub.trial_days_left} nap` : 'Próbaidő'
  if (sub.plan === 'basic') return 'Basic csomag'
  if (sub.plan === 'professional') return 'Professional csomag'
  return 'Nincs aktív csomag'
})
const planWarn = computed(() => ['expired', 'none'].includes(business.current?.subscription.plan ?? '') || business.current?.subscription.locked === true)
const trialDaysLeft = computed(() => business.current?.subscription.trial_days_left ?? null)

async function logout() {
  await auth.logout()
  business.clear()
  await router.push('/login')
}
</script>

<template>
  <AppShell :home="`${base}/dashboard`" :groups="groups" :footer-items="footerItems" :user-name="auth.user?.name" :user-sub="auth.user?.business?.name" @logout="logout">
    <template #user-extra>
      <v-chip v-if="planLabel" :to="`${base}/subscription`" size="small" class="mt-2 font-weight-bold" :color="planWarn ? 'warning' : undefined" :variant="planWarn ? 'flat' : 'tonal'" title="Előfizetés és csomag">
        <template #prepend><Star :size="12" class="mr-1" /></template>
        {{ planLabel }}
      </v-chip>
    </template>
    <template #top>
      <v-alert v-if="trialDaysLeft !== null" type="warning" class="mb-5" density="comfortable">
        Próbaidőszak: még {{ trialDaysLeft }} nap van hátra a teljes funkciókészletből.
        <RouterLink :to="`${base}/subscription`" class="font-weight-bold">Csomagválasztás</RouterLink>
      </v-alert>
    </template>
    <RouterView />
  </AppShell>
</template>
