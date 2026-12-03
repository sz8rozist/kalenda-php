<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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

function pickFile(file: File | File[] | null) {
  receiptFile.value = (Array.isArray(file) ? file[0] : file) ?? null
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
      <v-btn variant="outlined" :href="`/api/v1${base}/export`">Havi összesítő (CSV)</v-btn>
      <v-btn color="primary" type="button" @click="startNew" prepend-icon="$plus">Új kiadás</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showForm" width="640px" @close="showForm = false">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">{{ editingId ? 'Kiadás szerkesztése' : 'Új kiadás' }}</h2>
    <FormMessage :text="form.message.value" />
    <div class="d-grid gc-4 cols-sm-2">
      <v-select label="Kategória" :error-messages="form.error('category')" id="cat" :items="data?.categories.map((c) => ({ title: `${c.replace('_', ' ')}`, value: c }))" v-model="form.values.category" />
      <v-text-field type="number" label="Összeg (Ft)" :error-messages="form.error('amount_huf')" id="amt" v-model.number="form.values.amount_huf" min="1" />
      <v-text-field type="date" label="Dátum" :error-messages="form.error('expense_date')" id="dt" v-model="form.values.expense_date" />
      <v-text-field label="Szállító / partner" :error-messages="form.error('vendor')" id="ven" v-model="form.values.vendor" />
    </div>
    <v-file-input label="Bizonylat" id="rec" accept="application/pdf,image/jpeg,image/png" :error-messages="form.error('receipt')" hint="opcionális – pdf, jpg vagy png, legfeljebb 5 MB" persistent-hint prepend-icon="" prepend-inner-icon="" clearable class="mb-4" @update:model-value="pickFile" />
    <p v-if="editingId && hasReceipt" class="mt-n2 mb-4 text-body-medium">
      Jelenlegi bizonylat: <a :href="`/api/v1${base}/${editingId}/receipt`" target="_blank" rel="noopener" class="font-weight-medium text-primary">megnyitás</a>
      · <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="removeReceipt">törlés</v-btn>
      <span v-if="receiptFile" class="text-medium-emphasis"> (mentéskor lecserélődik)</span>
    </p>
    <v-checkbox v-model="form.values.is_recurring" label="Havonta ismétlődik" class="mb-5" />
    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
      <v-btn variant="outlined" type="button" @click="showForm = false">Mégse</v-btn>
    </div>
  </form>
  </Modal>

  <div class="mb-5 d-flex flex-wrap align-end ga-3">
    <v-select label="Kategória" :items="[{ title: 'Mind', value: '' }, ...(data?.categories.map((c) => ({ title: `${c.replace('_', ' ')}`, value: c })) ?? [])]" v-model="category" class="mt-1 w-44 text-body-medium font-weight-medium" />
    <v-text-field label="Partner" v-model="vendor" class="mt-1 w-44 text-body-medium font-weight-medium" />
    <v-text-field type="date" label="Ettől" v-model="from" class="mt-1 w-40 text-body-medium font-weight-medium" />
    <v-text-field type="date" label="Eddig" v-model="to" class="mt-1 w-40 text-body-medium font-weight-medium" />
  </div>

  <LoadingSpinner v-if="!data" />
  <v-card tag="p" v-else-if="data.expenses.content.length === 0" class="text-medium-emphasis pa-6">Nincs kiadás.</v-card>
  <v-card v-else class="overflow-x-auto pa-0">
    <v-table density="comfortable">
      <thead><tr class="border-b bc-soft text-medium-emphasis"><th class="px-4 py-3 font-weight-medium">Dátum</th><th class="px-4 py-3 font-weight-medium">Kategória</th><th class="px-4 py-3 font-weight-medium">Partner</th><th class="px-4 py-3 font-weight-medium">Összeg</th><th class="px-4 py-3" /></tr></thead>
      <tbody>
        <tr v-for="e in data.expenses.content" :key="e.id" class="border-b bc-soft last-nb">
          <td class="px-4 py-3">{{ e.expense_date }}</td>
          <td class="px-4 py-3">{{ e.category.replace('_', ' ') }}<span v-if="e.is_recurring" class="ms-2 rounded-pill bg-brand-soft px-2 py-1 text-body-small font-weight-medium text-primary">havi</span></td>
          <td class="px-4 py-3">{{ e.vendor ?? '–' }}<a v-if="e.has_receipt" :href="`/api/v1${base}/${e.id}/receipt`" target="_blank" rel="noopener" class="ms-2 text-body-small font-weight-medium text-primary">bizonylat</a></td>
          <td class="px-4 py-3 font-weight-medium">{{ formatHuf(e.amount_huf) }}</td>
          <td class="text-no-wrap px-4 py-3 text-right">
            <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="startEdit(e)" class="me-3">Szerkesztés</v-btn>
            <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(e)">Törlés</v-btn>
          </td>
        </tr>
      </tbody>
    </v-table>
  </v-card>
  <Pagination v-if="data && data.expenses.page.totalPages > 1" :page="pageNo" :total-pages="data.expenses.page.totalPages" :total-elements="data.expenses.page.totalElements" label="kiadás" @change="pageNo = $event; load()" />
</template>
