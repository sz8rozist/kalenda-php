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
    <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="!open" type="button" @click="open = true">Van bérleted vagy utalványod?</v-btn>
    <template v-else>
      <label class="label" for="passcode">Bérlet / utalvány kód</label>
      <div class="d-flex ga-2">
        <v-text-field density="compact" id="passcode" v-model="code" placeholder="pl. K7X2-M9PD" autocomplete="off" @keydown.enter.prevent="check" class="text-uppercase mt-0" />
        <v-btn variant="outlined" type="button" :disabled="busy || !code.trim()" @click="check" class="flex-shrink-0">Ellenőrzés</v-btn>
      </div>
      <p v-if="result" class="mt-1 fs-13 font-weight-medium" :class="result.valid ? 'text-success' : 'text-error'" role="status">{{ result.message }}</p>
      <p v-if="error && !result" class="mt-1 fs-13 font-weight-medium text-error" role="alert">{{ error }}</p>
    </template>
  </div>
</template>
