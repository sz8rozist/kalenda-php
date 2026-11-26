<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { dateOf } from '@/lib/dates'
import type { PageInfo } from '@/types/booking'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

interface Quote {
  id: number
  customer: { id: number; name: string; email: string | null } | null
  items: { name: string; qty: number; unit_price_huf: number }[]
  total_huf: number
  status: 'draft' | 'sent' | 'accepted' | 'converted'
  valid_until: string | null
  converted_invoice_id: number | null
  created_at: string | null
}

const STATUS: Record<Quote['status'], { label: string; cls: string }> = {
  draft: { label: 'piszkozat', cls: 'bg-surface-2 text-muted' },
  sent: { label: 'elküldve', cls: 'bg-brand-soft text-brand' },
  accepted: { label: 'elfogadva', cls: 'bg-ok-soft text-ok' },
  converted: { label: 'számlává alakítva', cls: 'bg-surface-2 text-muted' },
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}/quotes`

const data = ref<{ content: Quote[]; page: PageInfo } | null>(null)
const status = ref('')
const pageNo = ref(0)
const message = ref('')
const error = ref('')
const showForm = ref(false)
const editingId = ref<number | null>(null)
const items = ref<{ name: string; qty: number; unit_price_huf: number }[]>([])
const form = useForm({ customer_name: '', customer_email: '', valid_until: '' })

async function load() {
  const params = new URLSearchParams({ page: String(pageNo.value) })
  if (status.value) params.set('status', status.value)
  data.value = await api(`${base}?${params}`)
}
onMounted(load)
watch(status, () => {
  pageNo.value = 0
  void load()
})

function startNew() {
  editingId.value = null
  Object.assign(form.values, { customer_name: '', customer_email: '', valid_until: '' })
  items.value = [{ name: '', qty: 1, unit_price_huf: 0 }]
  showForm.value = true
}
function startEdit(q: Quote) {
  editingId.value = q.id
  Object.assign(form.values, { customer_name: q.customer?.name ?? '', customer_email: q.customer?.email ?? '', valid_until: q.valid_until ?? '' })
  items.value = q.items.map((i) => ({ ...i }))
  showForm.value = true
}

async function save() {
  message.value = ''
  const v = form.values
  const ok = await form.submit(async () => {
    await api(editingId.value ? `${base}/${editingId.value}` : base, {
      method: editingId.value ? 'PUT' : 'POST',
      json: { customer_name: v.customer_name, customer_email: v.customer_email || null, valid_until: v.valid_until || null, items: items.value },
    })
  })
  if (ok) {
    showForm.value = false
    message.value = 'Az ajánlat mentve.'
    await load()
  }
}

async function run(action: () => Promise<unknown>, ok: string) {
  message.value = ''
  error.value = ''
  try {
    await action()
    message.value = ok
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}
const setStatus = (q: Quote, s: Quote['status']) => run(() => api(`${base}/${q.id}/status`, { method: 'PATCH', json: { status: s } }), 'Az állapot módosítva.')
const convert = (q: Quote) => {
  if (!window.confirm('Számlává alakítod az ajánlatot? A számla kiállítása nem vonható vissza (csak sztornózható).')) return
  return run(() => api(`${base}/${q.id}/convert`, { method: 'POST' }), 'Az ajánlat számlává alakítva.')
}
const remove = (q: Quote) => {
  if (!window.confirm('Törlöd az ajánlatot?')) return
  return run(() => api(`${base}/${q.id}`, { method: 'DELETE' }), 'Az ajánlat törölve.')
}
const total = () => items.value.reduce((s, i) => s + Math.round((i.qty || 0) * (i.unit_price_huf || 0)), 0)
</script>

<template>
  <PageHeader title="Árajánlatok" subtitle="Állíts össze ajánlatot, és ha a vevő elfogadta, alakítsd egy lépésben számlává.">
    <template #actions>
      <button type="button" class="btn-primary" @click="startNew">Új ajánlat</button>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showForm" width="860px" @close="showForm = false">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">{{ editingId ? 'Ajánlat szerkesztése' : 'Új ajánlat' }}</h2>
    <FormMessage :text="form.message.value" />
    <div class="grid gap-x-4 sm:grid-cols-3">
      <FormField label="Vevő neve" for="qn" :error="form.error('customer_name')"><input id="qn" v-model="form.values.customer_name" class="input" /></FormField>
      <FormField label="Vevő e-mail" for="qe" :error="form.error('customer_email')"><input id="qe" v-model="form.values.customer_email" class="input" type="email" /></FormField>
      <FormField label="Érvényes eddig" for="qv" :error="form.error('valid_until')"><input id="qv" v-model="form.values.valid_until" class="input" type="date" /></FormField>
    </div>
    <h3 class="mb-2 mt-2 font-display text-base font-bold">Tételek</h3>
    <p v-if="form.error('items')" class="mb-2 text-[13px] font-semibold text-danger">{{ form.error('items') }}</p>
    <div v-for="(it, i) in items" :key="i" class="mb-3 grid items-start gap-2 sm:grid-cols-[2fr_90px_150px_auto]">
      <div><input v-model="it.name" class="input" placeholder="Megnevezés" aria-label="Megnevezés" /><p v-if="form.error(`items.${i}.name`)" class="mt-1 text-[13px] font-semibold text-danger">{{ form.error(`items.${i}.name`) }}</p></div>
      <div><input v-model.number="it.qty" class="input" type="number" min="0" step="any" aria-label="Mennyiség" /><p v-if="form.error(`items.${i}.qty`)" class="mt-1 text-[13px] font-semibold text-danger">{{ form.error(`items.${i}.qty`) }}</p></div>
      <div><input v-model.number="it.unit_price_huf" class="input" type="number" min="0" aria-label="Bruttó egységár (Ft)" /><p v-if="form.error(`items.${i}.unit_price_huf`)" class="mt-1 text-[13px] font-semibold text-danger">{{ form.error(`items.${i}.unit_price_huf`) }}</p></div>
      <button type="button" class="btn-ghost" :disabled="items.length === 1" aria-label="Tétel törlése" @click="items.splice(i, 1)">✕</button>
    </div>
    <button type="button" class="btn-ghost mb-4" @click="items.push({ name: '', qty: 1, unit_price_huf: 0 })">+ Tétel</button>
    <p class="mb-4 mt-0 text-sm text-muted">Összesen (bruttó): <b class="text-ink">{{ formatHuf(total()) }}</b></p>
    <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button><button type="button" class="btn-ghost" @click="showForm = false">Mégse</button></div>
  </form>
  </Modal>

  <div class="mb-5 flex flex-wrap items-end gap-3">
    <label class="text-sm font-semibold">Állapot
      <select v-model="status" class="input mt-1 !w-48"><option value="">Mind</option><option v-for="(s, k) in STATUS" :key="k" :value="k">{{ s.label }}</option></select>
    </label>
  </div>

  <LoadingSpinner v-if="!data" />
  <p v-else-if="data.content.length === 0" class="card text-muted">Nincs ajánlat.</p>
  <ul v-else class="m-0 grid list-none gap-3 p-0">
    <li v-for="q in data.content" :key="q.id" class="card !p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <b>{{ q.customer?.name }}</b>
          <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATUS[q.status].cls">{{ STATUS[q.status].label }}</span>
          <div class="text-sm text-muted">
            {{ q.items.map((i) => i.name).join(', ') }} · {{ q.created_at ? dateOf(q.created_at) : '' }}{{ q.valid_until ? ' · érvényes: ' + q.valid_until : '' }}
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-4 text-sm font-semibold">
          <b class="text-base">{{ formatHuf(q.total_huf) }}</b>
          <template v-if="q.status !== 'converted'">
            <select class="input !h-9 !w-40 !py-0 text-sm" :value="q.status" aria-label="Állapot" @change="setStatus(q, ($event.target as HTMLSelectElement).value as Quote['status'])">
              <option value="draft">piszkozat</option><option value="sent">elküldve</option><option value="accepted">elfogadva</option>
            </select>
            <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="startEdit(q)">Szerkesztés</button>
            <button type="button" class="btn-primary !h-9 !px-4 !text-sm" @click="convert(q)">Számlává alakítás</button>
            <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(q)">Törlés</button>
          </template>
          <RouterLink v-else :to="`/business/${businessId}/invoices`" class="text-brand no-underline">Számla megnyitása →</RouterLink>
        </div>
      </div>
    </li>
  </ul>
  <div v-if="data && data.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
    <span class="text-muted">{{ data.page.number + 1 }} / {{ data.page.totalPages }}</span>
    <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= data.page.totalPages" @click="pageNo++; load()">Következő →</button>
  </div>
</template>
