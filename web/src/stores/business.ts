import { api } from '@/lib/api'
import type { Business } from '@/types/business'
import { defineStore } from 'pinia'
import { ref } from 'vue'

/** Az aktuális vállalkozás adatlapja (név, csomag, próbaidő, szabályzat…) – a beállító oldalak frissítik. */
export const useBusinessStore = defineStore('business', () => {
  const current = ref<Business | null>(null)

  async function load(id: number | string, force = false) {
    if (!force && current.value && String(current.value.id) === String(id)) return
    current.value = await api<Business>(`/businesses/${id}`)
  }

  /** Egy mentés válasza az új állapot. */
  function set(business: Business) {
    current.value = business
  }

  function clear() {
    current.value = null
  }

  return { current, load, set, clear }
})
