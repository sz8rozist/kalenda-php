import { api } from '@/lib/api'
import type { PortalDashboard } from '@/types/staffPortal'
import { defineStore } from 'pinia'
import { ref } from 'vue'

/** A munkatársi portál közös állapota: a kezdőlap adatai (profil, vállalkozás, csomag-funkciók, be-/kicsekkolás). */
export const useStaffPortalStore = defineStore('staffPortal', () => {
  const dashboard = ref<PortalDashboard | null>(null)

  async function load(force = false) {
    if (!force && dashboard.value) return
    dashboard.value = await api<PortalDashboard>('/staff-portal/dashboard')
  }

  function clear() {
    dashboard.value = null
  }

  return { dashboard, load, clear }
})
