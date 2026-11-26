<script setup lang="ts">
defineProps<{ text?: string; tone?: 'error' | 'ok' }>()
</script>

<template>
  <p
    v-if="text"
    class="mb-4 rounded-xl px-3.5 py-3 text-sm font-semibold"
    :class="tone === 'ok' ? 'bg-ok-soft text-ok' : 'bg-danger-soft text-danger'"
    :role="tone === 'ok' ? 'status' : 'alert'"
  >
    {{ text }}
  </p>
</template>
