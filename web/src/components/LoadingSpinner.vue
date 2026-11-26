<script setup lang="ts">
// Betöltésjelző csak az adott komponensen (nem a teljes képernyőn): a tartalom helyén jelenik meg.
// size="sm": kis, balra igazított változat (pl. az időpontok betöltéséhez egy űrlapon belül).
withDefaults(defineProps<{ size?: 'md' | 'sm'; label?: string }>(), { size: 'md', label: 'Betöltés…' })
</script>

<template>
  <div role="status" aria-live="polite" class="flex" :class="size === 'sm' ? 'justify-start py-2' : 'justify-center py-10'">
    <span
      class="animate-spin rounded-full border-brand-soft border-t-brand"
      :class="size === 'sm' ? 'size-5 border-2' : 'size-8 border-[3px]'"
    />
    <span class="sr-only">{{ label }}</span>
  </div>
</template>
