<script setup lang="ts">
// Lapozó: Vuetify v-pagination + az összes tétel. A `page` 0-tól indul. Ha csak egy oldal van, nem jelenik meg.
const props = withDefaults(defineProps<{ page: number; totalPages: number; totalElements?: number; label?: string }>(), { label: 'tétel' })
const emit = defineEmits<{ change: [page: number] }>()

function go(p: number) {
  if (p - 1 !== props.page) emit('change', p - 1)
}
</script>

<template>
  <nav v-if="totalPages > 1" class="d-flex flex-wrap align-center justify-space-between ga-3 mt-4 text-body-medium" aria-label="Lapozás">
    <span class="text-medium-emphasis">
      {{ page + 1 }} / {{ totalPages }} oldal<template v-if="totalElements !== undefined"> · összesen {{ totalElements.toLocaleString('hu-HU') }} {{ label }}</template>
    </span>
    <v-pagination :model-value="page + 1" :length="totalPages" :total-visible="5" density="comfortable" rounded="lg" color="primary" @update:model-value="go" />
  </nav>
</template>
