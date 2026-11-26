<script setup lang="ts">
defineProps<{ label: string; for: string; error?: string; hint?: string }>()
</script>

<template>
  <div class="mb-4">
    <label class="label" :for="$props.for">{{ label }}</label>
    <slot />
    <p v-if="hint && !error" class="mt-1 text-[13px] text-muted">{{ hint }}</p>
    <p v-if="error" class="mt-1 text-[13px] font-semibold text-danger" role="alert">{{ error }}</p>
  </div>
</template>
