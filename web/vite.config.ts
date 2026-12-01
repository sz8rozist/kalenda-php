import vue from '@vitejs/plugin-vue'
import vuetify from 'vite-plugin-vuetify'
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'

// A /api és /sanctum hívásokat a Symfony API-ra proxyzzuk (cookie-s session + XSRF ugyanarról az origin-ről)
const apiTarget = process.env.API_URL ?? 'http://localhost:8000'

export default defineConfig({
  plugins: [vue(), vuetify({ autoImport: true })],
  // A Vuetify-komponenseket a vite-plugin-vuetify tölti be; előcsomagolás nélkül a dev szerver nem újratölt minden új komponensnél
  optimizeDeps: { exclude: ['vuetify'] },
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  server: {
    port: 5173,
    proxy: {
      '/api': { target: apiTarget, changeOrigin: false },
      '/sanctum': { target: apiTarget, changeOrigin: false },
      '/leiratkozas': { target: apiTarget, changeOrigin: false },
      // A feltöltött nyilvános képek (logó, borító, fotók)
      // Naptár-feed (.ics feliratkozás)
      '/calendar-feed': { target: apiTarget, changeOrigin: false },
      '/uploads': { target: apiTarget, changeOrigin: false },
    },
  },
})
