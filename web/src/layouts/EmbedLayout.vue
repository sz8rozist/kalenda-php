<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue'

// Keret nélküli nézet a beágyazáshoz: nincs fejléc / lábléc, a gazda-oldal hátterét nem takarja. A tartalom magasságát jelzi a
// szülő oldalnak (postMessage), így az /embed.js-sel az iframe pontosan akkora, amekkora a tartalom.
let observer: ResizeObserver | null = null

function reportHeight() {
  window.parent?.postMessage({ type: 'kalenda:height', height: document.documentElement.scrollHeight }, '*')
}

onMounted(() => {
  document.documentElement.style.background = 'transparent'
  document.body.style.background = 'transparent'
  observer = new ResizeObserver(reportHeight)
  observer.observe(document.body)
  reportHeight()
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <main class="mx-auto max-w-[860px] px-2 py-2"><RouterView /></main>
</template>
