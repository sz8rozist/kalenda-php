import { useAuthStore } from '@/stores/auth'
import { createRouter, createWebHistory } from 'vue-router'

declare module 'vue-router' {
  interface RouteMeta {
    title?: string
    /** Csak vendégeknek (belépés, regisztráció…): bejelentkezve a kezdőoldalra visz. */
    guest?: boolean
    /** Bejelentkezés kell. */
    auth?: boolean
  }
}

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    // A kezdőoldal (landing) a 6. fázisban jön; addig belépés vagy a saját kezdőoldal.
    { path: '/', redirect: () => (useAuthStore().user ? useAuthStore().homePath : '/login') },
    {
      path: '/',
      component: () => import('@/layouts/AuthLayout.vue'),
      meta: { guest: true },
      children: [
        { path: 'login', component: () => import('@/pages/auth/Login.vue'), meta: { title: 'Belépés' } },
        { path: 'register', component: () => import('@/pages/auth/Register.vue'), meta: { title: 'Regisztráció' } },
        { path: 'forgot-password', component: () => import('@/pages/auth/ForgotPassword.vue'), meta: { title: 'Elfelejtett jelszó' } },
        { path: 'reset-password/:token', component: () => import('@/pages/auth/ResetPassword.vue'), meta: { title: 'Új jelszó' } },
      ],
    },
    // Vállalkozás létrehozása (varázsló) – a 2. fázisban
    { path: '/business/setup', component: () => import('@/pages/Placeholder.vue'), meta: { auth: true, title: 'Vállalkozás létrehozása' } },
    {
      path: '/business/:businessId',
      component: () => import('@/layouts/BusinessLayout.vue'),
      meta: { auth: true },
      children: [
        { path: '', redirect: { name: 'dashboard' } },
        { path: 'dashboard', name: 'dashboard', component: () => import('@/pages/business/Dashboard.vue'), meta: { title: 'Irányítópult' } },
        { path: 'profile', name: 'profile', component: () => import('@/pages/business/Profile.vue'), meta: { title: 'Fiókbeállítások' } },
      ],
    },
    // Munkatársi portál és admin – a 6. fázisban
    { path: '/staff', component: () => import('@/pages/Placeholder.vue'), meta: { auth: true, title: 'Munkatársi portál' } },
    { path: '/admin', component: () => import('@/pages/Placeholder.vue'), meta: { auth: true, title: 'Admin' } },
    { path: '/:pathMatch(.*)*', component: () => import('@/pages/NotFound.vue'), meta: { title: 'Nem található' } },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  await auth.load()

  const needsAuth = to.matched.some((r) => r.meta.auth)
  if (needsAuth && !auth.user) {
    return { path: '/login', query: to.fullPath === '/' ? {} : { redirect: to.fullPath } }
  }
  if (to.matched.some((r) => r.meta.guest) && auth.user) {
    return auth.homePath
  }

  // Egy vállalkozó csak a saját vállalkozását látja (az admin bármelyiket).
  const businessId = to.params.businessId
  if (auth.user && businessId && !auth.user.roles.admin && String(auth.user.business?.id) !== String(businessId)) {
    return auth.homePath
  }
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} – Kalenda` : 'Kalenda – Időpontfoglalás és vállalkozásirányítás'
})
