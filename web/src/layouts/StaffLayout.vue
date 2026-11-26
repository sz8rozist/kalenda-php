<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { useAuthStore } from '@/stores/auth'
import { useStaffPortalStore } from '@/stores/staffPortal'
import { CalendarDays, Home, LifeBuoy, LogOut, Sun, Timer, UserRound } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRouter } from 'vue-router'

const router = useRouter()
const auth = useAuthStore()
const portal = useStaffPortalStore()

const timesheet = computed(() => !!portal.dashboard?.business.plan_features.timesheet)
const items = computed(() => [
  { label: 'Kezdőlap', path: '/staff', icon: Home, exact: true },
  { label: 'Naptáram', path: '/staff/calendar', icon: CalendarDays },
  { label: 'Szabadság', path: '/staff/leave-requests', icon: Sun },
  ...(timesheet.value ? [{ label: 'Munkaidőm', path: '/staff/timesheet', icon: Timer }] : []),
  { label: 'Profilom', path: '/staff/profile', icon: UserRound },
  { label: 'Hibabejelentés', path: '/staff/feedback', icon: LifeBuoy },
])

async function logout() {
  await auth.logout()
  portal.clear()
  await router.push('/login')
}
</script>

<template>
  <div class="flex min-h-screen items-start max-md:flex-col">
    <aside class="sticky top-0 flex h-screen w-[230px] shrink-0 flex-col bg-brand px-3.5 py-5 text-brand-soft max-md:static max-md:h-auto max-md:w-full">
      <RouterLink to="/staff" class="block px-2.5 pb-4 no-underline"><BrandLogo /></RouterLink>
      <nav class="min-h-0 flex-1 max-md:flex max-md:flex-wrap max-md:gap-1">
        <RouterLink
          v-for="item in items"
          :key="item.path"
          :to="item.path"
          :exact-active-class="item.exact ? '!bg-white !font-bold !text-brand' : ''"
          :active-class="item.exact ? '' : '!bg-white !font-bold !text-brand'"
          class="flex items-center gap-2.5 rounded-[10px] px-2.5 py-[9px] text-sm font-medium no-underline"
        >
          <component :is="item.icon" :size="18" /> {{ item.label }}
        </RouterLink>
      </nav>
      <div class="mt-3 border-t border-white/15 pt-3">
        <div class="px-2.5 pb-2">
          <div class="truncate text-sm font-bold text-white">{{ auth.user?.name }}</div>
          <div class="truncate text-xs text-brand-light">{{ portal.dashboard?.business.name ?? auth.user?.staff?.business.name }}</div>
        </div>
        <button type="button" class="flex w-full cursor-pointer items-center gap-2.5 rounded-[10px] border-0 bg-transparent px-2.5 py-[9px] text-left text-sm font-medium text-brand-soft" @click="logout">
          <LogOut :size="18" /> Kilépés
        </button>
      </div>
    </aside>
    <main class="min-w-0 flex-1 p-8 max-md:p-4">
      <RouterView v-if="portal.dashboard" />
    </main>
  </div>
</template>
