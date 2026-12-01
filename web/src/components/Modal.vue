<script setup lang="ts">
// Felugró ablak (popup) űrlapokhoz. A szülő v-if-fel jeleníti meg, a "close" eseményre elrejti.
import { X } from 'lucide-vue-next'

const props = withDefaults(defineProps<{ width?: string }>(), { width: '720px' })
const emit = defineEmits<{ close: [] }>()
</script>

<template>
  <v-dialog :model-value="true" :max-width="props.width" scrollable @update:model-value="emit('close')">
    <v-card class="pa-6 position-relative">
      <v-btn icon variant="text" size="small" class="position-absolute" style="top: 8px; right: 8px; z-index: 1" aria-label="Bezárás" @click="emit('close')">
        <X :size="20" />
      </v-btn>
      <slot />
    </v-card>
  </v-dialog>
</template>
