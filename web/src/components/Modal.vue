<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

// Felugró ablak (popup) űrlapokhoz. A szülő v-if-fel jeleníti meg, a "close" eseményre elrejti.
withDefaults(defineProps<{ width?: string }>(), { width: '720px' })
const emit = defineEmits<{ close: [] }>()
const panel = ref<HTMLElement | null>(null)

function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') emit('close')
}

onMounted(() => {
  document.addEventListener('keydown', onKey)
  document.body.style.overflow = 'hidden'
  // Az első beviteli mezőre ugrunk
  panel.value?.querySelector<HTMLElement>('input:not([type=hidden]), select, textarea')?.focus()
})
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKey)
  document.body.style.overflow = ''
})
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-ink/50 p-4 sm:py-10" @mousedown.self="emit('close')">
      <div ref="panel" role="dialog" aria-modal="true" class="card relative w-full" :style="{ maxWidth: width }">
        <button type="button" class="absolute right-3 top-3 cursor-pointer border-0 bg-transparent p-1 text-xl leading-none text-muted" aria-label="Bezárás" @click="emit('close')">✕</button>
        <slot />
      </div>
    </div>
  </Teleport>
</template>
