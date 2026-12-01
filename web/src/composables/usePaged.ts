import { computed, ref, watch, type Ref } from 'vue'

/** Kliensoldali lapozás egy már betöltött listához (ahol a szerver nem lapoz). A `page` 0-tól indul. */
export function usePaged<T>(source: Ref<readonly T[] | null | undefined>, size = 15) {
  const page = ref(0)
  const total = computed(() => source.value?.length ?? 0)
  const totalPages = computed(() => Math.max(1, Math.ceil(total.value / size)))
  const items = computed(() => (source.value ?? []).slice(page.value * size, (page.value + 1) * size))
  // A lista változásakor (szűrés, újratöltés) ne maradjunk egy már nem létező oldalon
  watch(total, () => {
    if (page.value >= totalPages.value) page.value = totalPages.value - 1
  })
  return { page, items, total, totalPages }
}
