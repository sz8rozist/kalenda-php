<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { api, ApiError } from '@/lib/api'
import { ref } from 'vue'

/**
 * Kép feltöltése / cseréje / törlése egy végpontra (POST: multipart `file`, DELETE: törlés). A válaszból az `url` mezőt (vagy a
 * `logo_url` / `cover_url` mezőt a `field` szerint) olvassa ki. A szerver újraméretezi és újrakódolja a képet.
 */
const props = defineProps<{ label: string; endpoint: string; hint?: string; field?: string; round?: boolean }>()
const url = defineModel<string | null>({ default: null })

const busy = ref(false)
const message = ref('')
const input = ref<HTMLInputElement | null>(null)

function pick(res: Record<string, unknown>): string | null {
  const value = res[props.field ?? 'url']
  return typeof value === 'string' ? value : null
}

async function run(action: () => Promise<Record<string, unknown>>) {
  busy.value = true
  message.value = ''
  try {
    url.value = pick(await action())
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    message.value = Object.values(e.errors)[0]?.[0] ?? e.message
  } finally {
    busy.value = false
    if (input.value) input.value.value = ''
  }
}

function upload(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (!file) return
  const body = new FormData()
  body.append('file', file)
  void run(() => api<Record<string, unknown>>(props.endpoint, { method: 'POST', body }))
}

function remove() {
  if (!window.confirm('Biztosan törlöd a képet?')) return
  void run(() => api<Record<string, unknown>>(props.endpoint, { method: 'DELETE' }))
}
</script>

<template>
  <div class="mb-5">
    <span class="label">{{ label }}</span>
    <FormMessage :text="message" />
    <div class="d-flex flex-wrap align-center ga-4">
      <img v-if="url" :src="url" :alt="label" class="h-24 mw-220 border bc-soft bg-background obj-cover" :class="round ? 'sz-96 rounded-pill' : 'rounded-lg'" />
      <span v-else class="d-grid h-24 w-24 pic rounded-lg bd-dashed bc-line text-body-small text-medium-emphasis" :class="round ? 'rounded-pill' : ''">nincs kép</span>
      <div class="d-flex flex-wrap ga-2">
        <v-btn variant="outlined" size="small" :class="{ 'pa-none op-60': busy }" class="text-body-medium">
          {{ url ? 'Csere' : 'Feltöltés' }}
          <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="busy" @change="upload" />
        </v-btn>
        <v-btn variant="outlined" size="small" v-if="url" type="button" :disabled="busy" @click="remove" class="text-body-medium">Törlés</v-btn>
      </div>
    </div>
    <p v-if="hint" class="mb-0 mt-2 text-body-small text-medium-emphasis">{{ hint }}</p>
  </div>
</template>
