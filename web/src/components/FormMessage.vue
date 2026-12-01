<script setup lang="ts">
defineProps<{ text?: string; tone?: 'error' | 'ok' }>()
</script>

<template>
  <v-alert v-if="text" :type="tone === 'ok' ? 'success' : 'error'" density="comfortable" class="mb-4" :role="tone === 'ok' ? 'status' : 'alert'">
    {{ text }}
  </v-alert>
</template>
