<script setup lang="ts">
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

  <div class="mb-4 flex flex-wrap gap-3">
    <select v-model="status" class="input max-w-[220px]">
      <option value="">Minden állapot</option>
      <option v-for="(l, k) in FEEDBACK_STATUS_LABEL" :key="k" :value="k">{{ l }}</option>
    </select>
    <select v-model="type" class="input max-w-[200px]">
      <option value="">Hiba és igény</option>
      <option value="bug">Hiba</option>
      <option value="feature">Igény</option>
    </select>
  </div>

  <LoadingSpinner v-if="!rows" />
  <p v-else-if="rows.content.length === 0" class="card text-muted">Nincs bejelentés.</p>
  <div v-else class="grid max-w-[820px] gap-4">
    <article v-for="r in rows.content" :key="r.id" class="card !p-4">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
          <div class="font-bold">{{ r.subject }}</div>
          <div class="text-sm text-muted">
            {{ r.type === 'bug' ? 'Hiba' : 'Igény' }} · {{ r.user?.name }} ({{ r.user?.email }})
            <template v-if="r.business"> · {{ r.business.name }}</template> · {{ stamp(r.created_at) }}
          </div>
        </div>
        <span class="rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-bold text-brand">{{ FEEDBACK_STATUS_LABEL[r.status] }}</span>
      </div>
      <p class="my-3 whitespace-pre-line">{{ r.message }}</p>
      <p v-if="r.page_url" class="mb-3 mt-0 text-xs text-muted">Oldal: {{ r.page_url }}</p>

      <FormMessage :text="drafts[r.id]?.message" />
      <FormMessage v-if="saved === r.id" text="Mentve." tone="ok" />
      <div v-if="drafts[r.id]" class="grid gap-3 border-t border-line-soft pt-3">
        <textarea v-model="drafts[r.id]!.admin_response" class="input" rows="2" placeholder="Válasz a felhasználónak (opcionális)" />
        <div class="flex flex-wrap gap-3">
          <select v-model="drafts[r.id]!.status" class="input max-w-[220px]">
            <option v-for="(l, k) in FEEDBACK_STATUS_LABEL" :key="k" :value="k">{{ l }}</option>
          </select>
          <button type="button" class="btn-primary !h-10" @click="save(r)">Mentés</button>
        </div>
      </div>
    </article>
    <div v-if="rows.page.totalPages > 1" class="flex items-center justify-between text-sm">
      <button type="button" class="btn-ghost !h-9" :disabled="page === 0" @click="go(page - 1)">← Előző</button>
      <span class="text-muted">{{ page + 1 }} / {{ rows.page.totalPages }}</span>
      <button type="button" class="btn-ghost !h-9" :disabled="page + 1 >= rows.page.totalPages" @click="go(page + 1)">Következő →</button>
    </div>
  </div>
</template>
