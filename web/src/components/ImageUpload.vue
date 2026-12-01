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
const files = ref<File | File[] | null>(null)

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
    files.value = null
  }
}

function upload(picked: File | File[] | null) {
  const file = Array.isArray(picked) ? picked[0] : picked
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
    <div class="text-body-medium font-weight-bold mb-1">{{ label }}</div>
    <FormMessage :text="message" />
    <div class="d-flex flex-wrap align-center ga-4">
      <v-avatar v-if="url" :size="96" :rounded="round ? 'circle' : 'lg'" class="border">
        <v-img :src="url" :alt="label" cover />
      </v-avatar>
      <v-avatar v-else :size="96" :rounded="round ? 'circle' : 'lg'" color="surface-variant" class="text-body-small text-medium-emphasis">nincs kép</v-avatar>
      <div class="d-flex flex-column ga-2 flex-grow-1 mw-320">
        <v-file-input
          v-model="files"
          :label="url ? 'Kép cseréje' : 'Kép feltöltése'"
          accept="image/jpeg,image/png,image/webp"
          :disabled="busy"
          :loading="busy"
          prepend-icon=""
          prepend-inner-icon=""
          @update:model-value="upload"
        />
        <div v-if="url"><v-btn variant="outlined" size="small" color="error" type="button" :disabled="busy" @click="remove">Kép törlése</v-btn></div>
      </div>
    </div>
    <p v-if="hint" class="mb-0 mt-2 text-body-small text-medium-emphasis">{{ hint }}</p>
  </div>
</template>
