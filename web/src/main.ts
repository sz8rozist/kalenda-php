import * as Sentry from '@sentry/vue'
import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { ApiError } from './lib/api'
import { router } from './router'
import { installAuthInterceptor } from './stores/auth'
import './styles/app.css'
import './styles/_generated.css'
import { vuetify } from './plugins/vuetify'

const app = createApp(App).use(createPinia()).use(router).use(vuetify)

// Hibajelentés (GlitchTip / Sentry): csak ha a build kapott DSN-t (VITE_SENTRY_DSN); a kliens hibáit (4xx) nem jelentjük
const sentryDsn = import.meta.env.VITE_SENTRY_DSN
if (sentryDsn) {
  Sentry.init({
    app,
    dsn: sentryDsn,
    environment: import.meta.env.MODE,
    tracesSampleRate: 0,
    beforeSend(event, hint) {
      const error = hint?.originalException
      return error instanceof ApiError && error.status < 500 ? null : event
    },
  })
}

// Lejárt session (401) → vissza a belépéshez
installAuthInterceptor(() => {
  const current = router.currentRoute.value
  if (current.matched.some((r) => r.meta.auth)) {
    router.replace({ path: '/login', query: { redirect: current.fullPath } })
  }
})

app.mount('#app')
