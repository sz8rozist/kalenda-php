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
    <div class="flex flex-wrap items-center gap-4">
      <img v-if="url" :src="url" :alt="label" class="h-24 max-w-[220px] border border-line-soft bg-page object-cover" :class="round ? 'size-24 rounded-full' : 'rounded-xl'" />
      <span v-else class="grid h-24 w-24 place-items-center rounded-xl border-[1.5px] border-dashed border-line text-xs text-muted" :class="round ? 'rounded-full' : ''">nincs kép</span>
      <div class="flex flex-wrap gap-2">
        <label class="btn-ghost !h-10 cursor-pointer !px-4 !text-sm" :class="{ 'pointer-events-none opacity-60': busy }">
          {{ url ? 'Csere' : 'Feltöltés' }}
          <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="busy" @change="upload" />
        </label>
        <button v-if="url" type="button" class="btn-ghost !h-10 !px-4 !text-sm" :disabled="busy" @click="remove">Törlés</button>
      </div>
    </div>
    <p v-if="hint" class="mb-0 mt-1.5 text-xs text-muted">{{ hint }}</p>
  </div>
</template>
