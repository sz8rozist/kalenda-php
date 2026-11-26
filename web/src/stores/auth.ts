import { api, ApiError, setUnauthenticatedHandler } from '@/lib/api'
import type { AuthResponse, Me } from '@/types/me'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

/** A bejelentkezett felhasználó: a GET /me az állapot forrása. */
export const useAuthStore = defineStore('auth', () => {
  const user = ref<Me | null>(null)
  const loaded = ref(false)

  /** Betölti a /me-t (egyszer; force-szal újra). A 401 = nincs bejelentkezve. */
  async function load(force = false) {
    if (loaded.value && !force) return
    try {
      user.value = await api<Me>('/me', { quiet401: true })
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) user.value = null
      else throw e
    } finally {
      loaded.value = true
    }
  }

  async function login(payload: { email: string; password: string; remember: boolean }) {
    const res = await api<AuthResponse>('/auth/login', { method: 'POST', json: payload })
    user.value = res.user
    loaded.value = true
  }

  async function register(payload: { name: string; email: string; password: string; password_confirmation: string }) {
    const res = await api<AuthResponse>('/auth/register', { method: 'POST', json: payload })
    user.value = res.user
    loaded.value = true
  }

  async function logout() {
    try {
      await api('/auth/logout', { method: 'POST', quiet401: true })
    } finally {
      clear()
    }
  }

  function clear() {
    user.value = null
    loaded.value = true
  }

  /** Belépés utáni kezdőoldal a /me `home` mezője szerint. */
  const homePath = computed(() => {
    const me = user.value
    if (!me) return '/login'
    switch (me.home) {
      case 'staff':
        return '/staff'
      case 'admin':
        return '/admin'
      case 'business':
        return `/business/${me.business?.id}/dashboard`
      default:
        return '/business/setup'
    }
  })

  return { user, loaded, load, login, register, logout, clear, homePath }
})

// Ha bármelyik hívás 401-et kap, a felhasználó kilépett (lejárt session) – az őrök a következő navigációnál átirányítanak.
export function installAuthInterceptor(onLoggedOut: () => void) {
  setUnauthenticatedHandler(() => {
    const auth = useAuthStore()
    if (auth.user) {
      auth.clear()
      onLoggedOut()
    }
  })
}
