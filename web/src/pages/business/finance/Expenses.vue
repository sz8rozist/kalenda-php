<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { toISO } from '@/lib/dates'
import type { Expense, ExpenseListing } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}/expenses`

const data = ref<ExpenseListing | null>(null)
const pageNo = ref(0)
const category = ref('')
const vendor = ref('')
const from = ref('')
const to = ref('')
const message = ref('')
const error = ref('')
const editingId = ref<number | null>(null)
const showForm = ref(false)
/** A kiválasztott bizonylat-fájl (pdf / jpg / png) és a szerkesztett kiadás jelenlegi bizonylata. */
const receiptFile = ref<File | null>(null)
const hasReceipt = ref(false)
const form = useForm({ category: 'egyéb', amount_huf: null as number | null, expense_date: toISO(new Date()), vendor: '', is_recurring: false })

async function load() {
  const params = new URLSearchParams({ page: String(pageNo.value) })
  for (const [k, v] of [['category', category.value], ['vendor', vendor.value], ['date_from', from.value], ['date_to', to.value]]) if (v) params.set(k!, v!)
  data.value = await api<ExpenseListing>(`${base}?${params}`)
}
onMounted(load)
let timer: ReturnType<typeof setTimeout> | undefined
watch([category, vendor, from, to], () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    pageNo.value = 0
    load()
  }, 300)
})

function startNew() {
  editingId.value = null
  receiptFile.value = null
  hasReceipt.value = false
  Object.assign(form.values, { category: 'egyéb', amount_huf: null, expense_date: toISO(new Date()), vendor: '', is_recurring: false })
  showForm.value = true
}
function startEdit(e: Expense) {
  editingId.value = e.id
  receiptFile.value = null
  hasReceipt.value = e.has_receipt
  Object.assign(form.values, { category: e.category, amount_huf: e.amount_huf, expense_date: e.expense_date, vendor: e.vendor ?? '', is_recurring: e.is_recurring })
  showForm.value = true
}

async function save() {
  message.value = ''
  const v = form.values
  const ok = await form.submit(async () => {
    if (editingId.value) {
      await api(`${base}/${editingId.value}`, { method: 'PATCH', json: { ...v, vendor: v.vendor || null } })
      if (receiptFile.value) await uploadReceipt(editingId.value, receiptFile.value)
    } else if (receiptFile.value) {
      // Bizonylattal együtt: multipart (a szerver a fájlt előbb ellenőrzi, így hibás fájlnál a kiadás sem jön létre)
      const body = new FormData()
      body.append('category', v.category)
      body.append('amount_huf', String(v.amount_huf ?? ''))
      body.append('expense_date', v.expense_date)
      if (v.vendor) body.append('vendor', v.vendor)
      body.append('is_recurring', v.is_recurring ? '1' : '0')
      body.append('receipt', receiptFile.value)
      await api(base, { method: 'POST', body })
    } else {
      await api(base, { method: 'POST', json: { ...v, vendor: v.vendor || null } })
    }
  })
  if (ok) {
    showForm.value = false
    message.value = 'A kiadás mentve.'
    await load()
  }
}

async function uploadReceipt(id: number, file: File) {
  const body = new FormData()
  body.append('receipt', file)
  await api(`${base}/${id}/receipt`, { method: 'POST', body })
}

async function removeReceipt() {
  if (!editingId.value || !window.confirm('Törlöd a bizonylatot?')) return
  await api(`${base}/${editingId.value}/receipt`, { method: 'DELETE' })
  hasReceipt.value = false
  await load()
}

function pickFile(event: Event) {
  receiptFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

async function remove(e: Expense) {
  if (!window.confirm(`Törlöd: ${e.category} – ${formatHuf(e.amount_huf)}?`)) return
  error.value = ''
  try {
    await api(`${base}/${e.id}`, { method: 'DELETE' })
    await load()
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'Hiba történt.'
  }
}
</script>

<template>
  <PageHeader title="Kiadások" subtitle="Bérleti díj, anyagköltség és egyéb költségek – az ismétlődők havonta.">
    <template #actions>
      <a :href="`/api/v1${base}/export`" class="btn-ghost no-underline">Havi összesítő (CSV)</a>
      <button type="button" class="btn-primary" @click="startNew">Új kiadás</button>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showForm" width="640px" @close="showForm = false">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">{{ editingId ? 'Kiadás szerkesztése' : 'Új kiadás' }}</h2>
    <FormMessage :text="form.message.value" />
    <div class="grid gap-x-4 sm:grid-cols-2">
      <FormField label="Kategória" for="cat" :error="form.error('category')">
        <select id="cat" v-model="form.values.category" class="input"><option v-for="c in data?.categories" :key="c" :value="c">{{ c.replace('_', ' ') }}</option></select>
      </FormField>
      <FormField label="Összeg (Ft)" for="amt" :error="form.error('amount_huf')"><input id="amt" v-model.number="form.values.amount_huf" class="input" type="number" min="1" /></FormField>
      <FormField label="Dátum" for="dt" :error="form.error('expense_date')"><input id="dt" v-model="form.values.expense_date" class="input" type="date" /></FormField>
      <FormField label="Szállító / partner" for="ven" :error="form.error('vendor')"><input id="ven" v-model="form.values.vendor" class="input" /></FormField>
    </div>
    <FormField label="Bizonylat" for="rec" :error="form.error('receipt')" hint="opcionális – pdf, jpg vagy png, legfeljebb 5 MB">
      <input id="rec" type="file" accept="application/pdf,image/jpeg,image/png" class="input !h-auto py-2.5" @change="pickFile" />
    </FormField>
    <p v-if="editingId && hasReceipt" class="-mt-2 mb-4 text-sm">
      Jelenlegi bizonylat: <a :href="`/api/v1${base}/${editingId}/receipt`" target="_blank" rel="noopener" class="font-semibold text-brand">megnyitás</a>
      · <button type="button" class="cursor-pointer border-0 bg-transparent p-0 font-semibold text-danger" @click="removeReceipt">törlés</button>
      <span v-if="receiptFile" class="text-muted"> (mentéskor lecserélődik)</span>
    </p>
    <label class="mb-5 flex items-center gap-2 text-sm"><input v-model="form.values.is_recurring" type="checkbox" class="size-[18px] accent-brand" /> Havonta ismétlődik</label>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
      <button type="button" class="btn-ghost" @click="showForm = false">Mégse</button>
    </div>
  </form>
  </Modal>

  <div class="mb-5 flex flex-wrap items-end gap-3">
    <label class="text-sm font-semibold">Kategória<select v-model="category" class="input mt-1 !w-44"><option value="">Mind</option><option v-for="c in data?.categories" :key="c" :value="c">{{ c.replace('_', ' ') }}</option></select></label>
    <label class="text-sm font-semibold">Partner<input v-model="vendor" class="input mt-1 !w-44" /></label>
    <label class="text-sm font-semibold">Ettől<input v-model="from" type="date" class="input mt-1 !w-40" /></label>
    <label class="text-sm font-semibold">Eddig<input v-model="to" type="date" class="input mt-1 !w-40" /></label>
  </div>

  <LoadingSpinner v-if="!data" />
  <p v-else-if="data.expenses.content.length === 0" class="card text-muted">Nincs kiadás.</p>
  <div v-else class="card overflow-x-auto !p-0">
    <table class="w-full border-collapse text-left text-sm">
      <thead><tr class="border-b border-line-soft text-muted"><th class="px-4 py-3 font-semibold">Dátum</th><th class="px-4 py-3 font-semibold">Kategória</th><th class="px-4 py-3 font-semibold">Partner</th><th class="px-4 py-3 font-semibold">Összeg</th><th class="px-4 py-3" /></tr></thead>
      <tbody>
        <tr v-for="e in data.expenses.content" :key="e.id" class="border-b border-line-soft last:border-0">
          <td class="px-4 py-3">{{ e.expense_date }}</td>
          <td class="px-4 py-3">{{ e.category.replace('_', ' ') }}<span v-if="e.is_recurring" class="ml-2 rounded-full bg-brand-soft px-2 py-0.5 text-xs font-semibold text-brand">havi</span></td>
          <td class="px-4 py-3">{{ e.vendor ?? '–' }}<a v-if="e.has_receipt" :href="`/api/v1${base}/${e.id}/receipt`" target="_blank" rel="noopener" class="ml-2 text-xs font-semibold text-brand">bizonylat</a></td>
          <td class="px-4 py-3 font-semibold">{{ formatHuf(e.amount_huf) }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-right">
            <button type="button" class="mr-3 cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="startEdit(e)">Szerkesztés</button>
            <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(e)">Törlés</button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
  <div v-if="data && data.expenses.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
    <span class="text-muted">{{ data.expenses.page.number + 1 }} / {{ data.expenses.page.totalPages }}</span>
    <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= data.expenses.page.totalPages" @click="pageNo++; load()">Következő →</button>
  </div>
</template>
