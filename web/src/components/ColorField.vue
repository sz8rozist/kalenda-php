<script setup lang="ts">
import { PALETTE } from '@/types/offering'
import { Check, Palette } from 'lucide-vue-next'

defineProps<{ label?: string; error?: string }>()
const model = defineModel<string>({ required: true })
</script>

<template>
  <div class="mb-4">
    <div v-if="label" class="text-body-medium font-weight-bold mb-1">{{ label }}</div>
  <div class="d-flex flex-wrap align-center ga-2">
    <v-btn
      v-for="color in PALETTE"
      :key="color"
      icon
      size="small"
      variant="flat"
      :color="color"
      :aria-label="`Szín: ${color}`"
      :aria-pressed="model === color"
      @click="model = color"
    >
      <Check v-if="model === color" :size="16" color="#fff" />
    </v-btn>
    <v-menu :close-on-content-click="false">
      <template #activator="{ props: menu }">
        <v-btn v-bind="menu" icon size="small" variant="outlined" aria-label="Egyedi szín"><Palette :size="16" /></v-btn>
      </template>
      <v-color-picker v-model="model" mode="hex" :modes="['hex']" hide-inputs elevation="4" />
    </v-menu>
  </div>
    <p v-if="error" class="mt-1 mb-0 text-body-small font-weight-medium text-error" role="alert">{{ error }}</p>
  </div>
</template>
