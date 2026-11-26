import { createRouter, createWebHistory } from 'vue-router'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      component: () => import('@/layouts/AuthLayout.vue'),
      children: [
        { path: 'login', component: () => import('@/pages/auth/Login.vue'), meta: { title: 'Belépés' } },
      ],
    },
    {
      path: '/business/:businessId',
      component: () => import('@/layouts/BusinessLayout.vue'),
      children: [
        { path: '', redirect: { name: 'dashboard' } },
        { path: 'dashboard', name: 'dashboard', component: () => import('@/pages/business/Dashboard.vue'), meta: { title: 'Irányítópult' } },
      ],
    },
    { path: '/:pathMatch(.*)*', component: () => import('@/pages/NotFound.vue'), meta: { title: 'Nem található' } },
  ],
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} – Kalenda` : 'Kalenda – Időpontfoglalás és vállalkozásirányítás'
})
