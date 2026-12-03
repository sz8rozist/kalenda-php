<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api, ApiError } from '@/lib/api'
import { FEEDBACK_STATUS_LABEL, type AdminFeedback, type FeedbackStatus, type Paged } from '@/types/admin'
import { onMounted, reactive, ref, watch } from 'vue'

const rows = ref<Paged<AdminFeedback> | null>(null)
const status = ref('')
const type = ref('')
const page = ref(0)
/** Szerkesztés alatt álló válasz / állapot bejelentésenként. */
const drafts = reactive<Record<number, { status: FeedbackStatus; admin_response: string; message: string }>>({})
const saved = ref<number | null>(null)

async function load() {
  const q = new URLSearchParams({ page: String(page.value), size: '20' })
  if (status.value) q.set('status', status.value)
  if (type.value) q.set('type', type.value)
  rows.value = await api<Paged<AdminFeedback>>(`/admin/feedback?${q}`)
  for (const r of rows.value.content) drafts[r.id] = { status: r.status, admin_response: r.admin_response ?? '', message: '' }
}
onMounted(load)
watch([status, type], () => ((page.value = 0), load()))

async function save(r: AdminFeedback) {
  const d = drafts[r.id]!
  d.message = ''
  saved.value = null
  try {
    const updated = await api<AdminFeedback>(`/admin/feedback/${r.id}`, { method: 'PATCH', json: { status: d.status, admin_response: d.admin_response || null } })
    Object.assign(r, updated)
    saved.value = r.id
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    d.message = Object.values(e.errors)[0]?.[0] ?? e.message
  }
}

const go = (p: number) => ((page.value = p), load())
const stamp = (iso: string | null) => (iso ? iso.slice(0, 16).replace('T', ' ') : '')
</script>

<template>
  <PageHeader title="Bejelentések" subtitle="A felhasználók hiba- és igénybejelentései." />

  <div class="mb-4 d-flex flex-wrap ga-3">
    <v-select density="compact" hide-details :items="[{ title: 'Minden állapot', value: '' }, ...Object.entries(FEEDBACK_STATUS_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))]" v-model="status" class="mw-220 mt-0" />
    <v-select density="compact" hide-details :items="[{ title: 'Hiba és igény', value: '' }, { title: 'Hiba', value: 'bug' }, { title: 'Igény', value: 'feature' }]" v-model="type" class="mw-200 mt-0" />
  </div>

  <LoadingSpinner v-if="!rows" />
  <v-card tag="p" v-else-if="rows.content.length === 0" class="text-medium-emphasis pa-6">Nincs bejelentés.</v-card>
  <div v-else class="d-grid mw-820 ga-4">
    <v-card tag="article" v-for="r in rows.content" :key="r.id" class="pa-4">
      <div class="d-flex flex-wrap align-start justify-space-between ga-2">
        <div>
          <div class="font-weight-bold">{{ r.subject }}</div>
          <div class="text-body-medium text-medium-emphasis">
            {{ r.type === 'bug' ? 'Hiba' : 'Igény' }} · {{ r.user?.name }} ({{ r.user?.email }})
            <template v-if="r.business"> · {{ r.business.name }}</template> · {{ stamp(r.created_at) }}
          </div>
        </div>
        <span class="rounded-pill bg-brand-soft px-3 py-1 text-body-small font-weight-bold text-primary">{{ FEEDBACK_STATUS_LABEL[r.status] }}</span>
      </div>
      <p class="my-3 pre-line">{{ r.message }}</p>
      <p v-if="r.page_url" class="mb-3 mt-0 text-body-small text-medium-emphasis">Oldal: {{ r.page_url }}</p>

      <FormMessage :text="drafts[r.id]?.message" />
      <FormMessage v-if="saved === r.id" text="Mentve." tone="ok" />
      <div v-if="drafts[r.id]" class="d-grid ga-3 border-t bc-soft pt-3">
        <v-textarea density="compact" hide-details v-model="drafts[r.id]!.admin_response" rows="2" placeholder="Válasz a felhasználónak (opcionális)" class="mt-0" />
        <div class="d-flex flex-wrap ga-3">
          <v-select density="compact" hide-details :items="Object.entries(FEEDBACK_STATUS_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))" v-model="drafts[r.id]!.status" class="mw-220 mt-0" />
          <v-btn color="primary" size="small" type="button" @click="save(r)">Mentés</v-btn>
        </div>
      </div>
    </v-card>
    <Pagination v-if="rows.page.totalPages > 1" :page="page" :total-pages="rows.page.totalPages" :total-elements="rows.page.totalElements" label="bejelentés" @change="go" />
  </div>
</template>
