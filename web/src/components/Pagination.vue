<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { computed } from 'vue'

// Lapozó: sorszámozott oldalak (a közelieket mutatja, a távolabbiakat „…” jelöli), előző / következő gomb és az összes tétel.
// A `page` 0-tól indul. Ha csak egy oldal van, nem jelenik meg.
const props = withDefaults(defineProps<{ page: number; totalPages: number; totalElements?: number; label?: string }>(), { label: 'tétel' })
const emit = defineEmits<{ change: [page: number] }>()

const pages = computed<(number | '…')[]>(() => {
  const last = props.totalPages - 1
  const cur = props.page
  const set = new Set<number>([0, last, cur, cur - 1, cur + 1])
  if (cur <= 2) [2, 3].forEach((n) => set.add(n))
  if (cur >= last - 2) [last - 2, last - 3].forEach((n) => set.add(n))
  const sorted = [...set].filter((n) => n >= 0 && n <= last).sort((a, b) => a - b)
  const out: (number | '…')[] = []
  sorted.forEach((n, i) => {
    if (i > 0 && n - sorted[i - 1]! > 1) out.push('…')
    out.push(n)
  })
  return out
})

function go(p: number) {
  if (p >= 0 && p < props.totalPages && p !== props.page) emit('change', p)
}
</script>

<template>
  <nav v-if="totalPages > 1" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="Lapozás">
    <span class="text-muted">
      {{ page + 1 }} / {{ totalPages }} oldal<template v-if="totalElements !== undefined"> · összesen {{ totalElements.toLocaleString('hu-HU') }} {{ label }}</template>
    </span>
    <div class="flex items-center gap-1">
      <button type="button" class="btn-ghost !h-9 !px-2.5" :disabled="page === 0" aria-label="Előző oldal" @click="go(page - 1)"><ChevronLeft :size="16" /></button>
      <template v-for="(p, i) in pages" :key="i">
        <span v-if="p === '…'" class="px-1.5 text-muted" aria-hidden="true">…</span>
        <button
          v-else
          type="button"
          class="hidden h-9 min-w-9 cursor-pointer rounded-xl border-[1.5px] px-2 text-sm font-bold sm:inline-flex sm:items-center sm:justify-center"
          :class="p === page ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink hover:bg-surface-2'"
          :aria-current="p === page ? 'page' : undefined"
          :aria-label="`${p + 1}. oldal`"
          @click="go(p)"
        >
          {{ p + 1 }}
        </button>
      </template>
      <button type="button" class="btn-ghost !h-9 !px-2.5" :disabled="page + 1 >= totalPages" aria-label="Következő oldal" @click="go(page + 1)"><ChevronRight :size="16" /></button>
    </div>
  </nav>
</template>
