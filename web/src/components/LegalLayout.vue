<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'

/** Közös keret a jogi oldalakhoz (ÁSZF, adatkezelés, impresszum, sütik): fejléc, tartalom, oldalak közti navigáció. */
withDefaults(defineProps<{ heading: string; effective?: string }>(), { effective: '2026. október 27.' })
</script>

<template>
  <div class="min-h-screen bg-page text-ink">
    <header class="mx-auto flex max-w-[820px] items-center justify-between gap-3 px-4 pb-2 pt-6">
      <RouterLink to="/" aria-label="Kalenda – kezdőlap" class="no-underline"><BrandLogo dark /></RouterLink>
      <RouterLink to="/" class="text-sm font-semibold text-brand-dark">← Vissza a kezdőlapra</RouterLink>
    </header>

    <main class="legal-doc mx-auto mt-2 max-w-[820px] rounded-2xl border border-line bg-white px-8 pb-10 pt-8 max-sm:rounded-none max-sm:border-x-0 max-sm:px-[18px]">
      <h1 class="m-0 mb-1 font-display text-[30px] leading-tight max-sm:text-[25px]">{{ heading }}</h1>
      <p class="m-0 mb-6 text-sm text-muted">Hatályos: {{ effective }}</p>
      <slot />
    </main>

    <footer class="mx-auto flex max-w-[820px] flex-wrap gap-x-5 gap-y-2 px-4 pb-10 pt-5 text-sm">
      <RouterLink to="/aszf" class="font-semibold text-ink">Általános Szerződési Feltételek</RouterLink>
      <RouterLink to="/adatkezeles" class="font-semibold text-ink">Adatkezelési tájékoztató</RouterLink>
      <RouterLink to="/suti" class="font-semibold text-ink">Süti-tájékoztató</RouterLink>
      <RouterLink to="/impresszum" class="font-semibold text-ink">Impresszum</RouterLink>
    </footer>
  </div>
</template>

<style>
.legal-doc h2 { font-family: var(--font-display); font-size: 19px; margin: 28px 0 8px; }
.legal-doc p, .legal-doc li { font-size: 15px; line-height: 1.65; color: var(--color-ink-2); margin-top: 0; }
.legal-doc ul, .legal-doc ol { padding-left: 22px; }
.legal-doc li { margin: 4px 0; }
.legal-doc a { color: var(--color-brand-dark); text-decoration: underline; }
.legal-doc .data { border-collapse: collapse; width: 100%; margin: 12px 0; font-size: 15px; }
.legal-doc .data th, .legal-doc .data td { text-align: left; padding: 9px 12px; border-bottom: 1px solid var(--color-line); vertical-align: top; }
.legal-doc .data th { width: 34%; color: var(--color-muted); font-weight: 600; }
.legal-doc .note { background: var(--color-brand-soft); border-radius: 10px; padding: 12px 14px; }
</style>
