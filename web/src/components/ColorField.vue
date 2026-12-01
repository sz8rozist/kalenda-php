<script setup lang="ts">
import { PALETTE } from '@/types/offering'

const model = defineModel<string>({ required: true })
</script>

<template>
  <div class="d-flex flex-wrap align-center ga-2">
    <button
      v-for="color in PALETTE"
      :key="color"
      type="button"
      class="sz-32 cursor-pointer rounded-pill bw-2"
      :class="model === color ? 'bc-ink' : 'bc-transparent'"
      :style="{ background: color }"
      :aria-label="`Szín: ${color}`"
      :aria-pressed="model === color"
      @click="model = color"
    />
    <input v-model="model" type="color" class="sz-32 cursor-pointer rounded-pill border bc-line bg-white pa-1" aria-label="Egyedi szín" />
  </div>
</template>
