import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { router } from './router'
import { installAuthInterceptor } from './stores/auth'
import './styles.css'

const app = createApp(App).use(createPinia()).use(router)

// Lejárt session (401) → vissza a belépéshez
installAuthInterceptor(() => {
  const current = router.currentRoute.value
  if (current.matched.some((r) => r.meta.auth)) {
    router.replace({ path: '/login', query: { redirect: current.fullPath } })
  }
})

app.mount('#app')
