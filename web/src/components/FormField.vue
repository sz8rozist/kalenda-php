<script setup lang="ts">
defineProps<{ label: string; for: string; error?: string; hint?: string }>()
</script>

<template>
  <div class="mb-4">
    <label class="label" :for="$props.for">{{ label }}</label>
    <slot />
    <p v-if="hint && !error" class="mt-1 fs-13 text-medium-emphasis">{{ hint }}</p>
    <p v-if="error" class="mt-1 fs-13 font-weight-medium text-error" role="alert">{{ error }}</p>
  </div>
</template>
