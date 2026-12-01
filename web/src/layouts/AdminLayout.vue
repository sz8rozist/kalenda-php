<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { Building2, CalendarDays, Gauge, LifeBuoy, UserRound } from 'lucide-vue-next'
import { useRouter } from 'vue-router'
import AppShell, { type ShellGroup } from './AppShell.vue'

const router = useRouter()
const auth = useAuthStore()

const groups: ShellGroup[] = [
  {
    items: [
      { label: 'Áttekintés', to: '/admin', icon: Gauge, exact: true },
      { label: 'Vállalkozások', to: '/admin/businesses', icon: Building2 },
      { label: 'Foglalások', to: '/admin/appointments', icon: CalendarDays },
      { label: 'Bejelentések', to: '/admin/feedback', icon: LifeBuoy },
      { label: 'Fiókbeállítások', to: '/admin/profile', icon: UserRound },
    ],
  },
]

async function logout() {
  await auth.logout()
  await router.push('/login')
}
</script>

<template>
  <AppShell home="/admin" :groups="groups" subtitle="Platform-admin" :user-name="auth.user?.name" @logout="logout">
    <RouterView />
  </AppShell>
</template>
