<script setup lang="ts">
withDefaults(defineProps<{ dark?: boolean; size?: number }>(), { dark: false, size: 36 })
</script>

<template>
  <span class="d-inline-flex align-center ga-3">
    <span class="d-grid pic rounded-[10px] bg-white" :style="{ width: size + 'px', height: size + 'px' }">
      <svg aria-hidden="true" :width="size * 0.6" :height="size * 0.6" viewBox="0 0 24 24" fill="none" stroke="#086288" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="5" width="18" height="16" rx="3" />
        <path d="M8 3v4M16 3v4M3 10h18M9 15l2 2 4-4" />
      </svg>
    </span>
    <b class="font-display fs-22 font-weight-bold" :class="dark ? 'text-primary' : 'text-white'">Kalenda</b>
  </span>
</template>
