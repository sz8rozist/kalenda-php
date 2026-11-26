<script setup lang="ts">
import { PALETTE } from '@/types/offering'

const model = defineModel<string>({ required: true })
</script>

<template>
  <div class="flex flex-wrap items-center gap-2">
    <button
      v-for="color in PALETTE"
      :key="color"
      type="button"
      class="size-8 cursor-pointer rounded-full border-2"
      :class="model === color ? 'border-ink' : 'border-transparent'"
      :style="{ background: color }"
      :aria-label="`Szín: ${color}`"
      :aria-pressed="model === color"
      @click="model = color"
    />
    <input v-model="model" type="color" class="size-8 cursor-pointer rounded-full border border-line bg-white p-0.5" aria-label="Egyedi szín" />
  </div>
</template>
