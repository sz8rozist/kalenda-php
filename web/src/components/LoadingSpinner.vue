<script setup lang="ts">
// Betöltésjelző csak az adott komponensen (nem a teljes képernyőn): a tartalom helyén jelenik meg.
// size="sm": kis, balra igazított változat (pl. az időpontok betöltéséhez egy űrlapon belül).
withDefaults(defineProps<{ size?: 'md' | 'sm'; label?: string }>(), { size: 'md', label: 'Betöltés…' })
</script>

<template>
  <div role="status" aria-live="polite" class="d-flex" :class="size === 'sm' ? 'justify-start py-2' : 'justify-center py-10'">
    <v-progress-circular indeterminate color="primary" :size="size === 'sm' ? 20 : 36" :width="size === 'sm' ? 2 : 3" />
    <span class="sr-only">{{ label }}</span>
  </div>
</template>
