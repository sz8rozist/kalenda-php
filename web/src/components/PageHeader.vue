<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>()
</script>

<template>
  <header class="d-flex flex-wrap align-start justify-space-between ga-3 mb-6">
    <div>
      <h1 class="text-headline-small font-weight-bold ma-0">{{ title }}</h1>
      <p v-if="subtitle" class="text-medium-emphasis mt-1 mb-0">{{ subtitle }}</p>
    </div>
    <div class="d-flex flex-wrap ga-2"><slot name="actions" /></div>
  </header>
</template>
