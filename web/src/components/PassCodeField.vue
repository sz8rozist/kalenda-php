<script setup lang="ts">
import { api } from '@/lib/api'
import { ref, watch } from 'vue'

/** „Bérleted vagy utalványod van?” – a kód előzetes ellenőrzése a foglalási űrlapon (a kód a v-modelbe kerül). */
const props = defineProps<{ slug: string; serviceId: number | null; error?: string }>()
const code = defineModel<string>({ default: '' })
// Az ellenőrzés eredménye: a szülő tudja meg, hogy fedezett-e (nem kér online fizetést).
const covered = defineModel<boolean>('covered', { default: false })

const open = ref(false)
const result = ref<{ valid: boolean; message: string } | null>(null)
const busy = ref(false)

watch([code, () => props.serviceId], () => {
  result.value = null
  covered.value = false
})

async function check() {
  if (!code.value.trim() || !props.serviceId) return
  busy.value = true
  try {
    result.value = await api<{ valid: boolean; message: string }>(`/public/businesses/${props.slug}/check-pass`, {
      method: 'POST',
      json: { code: code.value.trim(), service_id: props.serviceId },
    })
    covered.value = result.value.valid
  } catch {
    result.value = { valid: false, message: 'Az ellenőrzés most nem sikerült.' }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="mb-4">
    <button v-if="!open" type="button" class="cursor-pointer border-0 bg-transparent p-0 text-sm font-semibold text-brand" @click="open = true">Van bérleted vagy utalványod?</button>
    <template v-else>
      <label class="label" for="passcode">Bérlet / utalvány kód</label>
      <div class="flex gap-2">
        <input id="passcode" v-model="code" class="input uppercase" placeholder="pl. K7X2-M9PD" autocomplete="off" @keydown.enter.prevent="check" />
        <button type="button" class="btn-ghost shrink-0" :disabled="busy || !code.trim()" @click="check">Ellenőrzés</button>
      </div>
      <p v-if="result" class="mt-1 text-[13px] font-semibold" :class="result.valid ? 'text-ok' : 'text-danger'" role="status">{{ result.message }}</p>
      <p v-if="error && !result" class="mt-1 text-[13px] font-semibold text-danger" role="alert">{{ error }}</p>
    </template>
  </div>
</template>
