<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { useStaffPortalStore } from '@/stores/staffPortal'
import { CalendarDays, Home, LifeBuoy, Sun, Timer, UserRound } from 'lucide-vue-next'
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import AppShell, { type ShellGroup } from './AppShell.vue'

const router = useRouter()
const auth = useAuthStore()
const portal = useStaffPortalStore()

const timesheet = computed(() => !!portal.dashboard?.business.plan_features.timesheet)
const groups = computed<ShellGroup[]>(() => [
  {
    items: [
      { label: 'Kezdőlap', to: '/staff', icon: Home, exact: true },
      { label: 'Naptáram', to: '/staff/calendar', icon: CalendarDays },
      { label: 'Szabadság', to: '/staff/leave-requests', icon: Sun },
      ...(timesheet.value ? [{ label: 'Munkaidőm', to: '/staff/timesheet', icon: Timer }] : []),
      { label: 'Profilom', to: '/staff/profile', icon: UserRound },
      { label: 'Hibabejelentés', to: '/staff/feedback', icon: LifeBuoy },
    ],
  },
])

async function logout() {
  await auth.logout()
  portal.clear()
  await router.push('/login')
}
</script>

<template>
  <AppShell home="/staff" :groups="groups" :user-name="auth.user?.name" :user-sub="portal.dashboard?.business.name ?? auth.user?.staff?.business.name" @logout="logout">
    <RouterView v-if="portal.dashboard" />
  </AppShell>
</template>
