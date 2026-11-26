<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>()
</script>

<template>
  <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
      <h1 class="m-0 font-display text-[28px] font-extrabold">{{ title }}</h1>
      <p v-if="subtitle" class="mb-0 mt-1 text-muted">{{ subtitle }}</p>
    </div>
    <div class="flex flex-wrap gap-2"><slot name="actions" /></div>
  </header>
</template>
