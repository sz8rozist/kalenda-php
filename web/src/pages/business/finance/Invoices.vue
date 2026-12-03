<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { dateOf } from '@/lib/dates'
import type { PageInfo } from '@/types/booking'
import { METHOD_LABEL } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

interface Invoice {
  id: number
  kind: 'invoice' | 'receipt'
  number: string | null
  customer: { id: number; name: string; email: string | null } | null
  total_huf: number
  issued_at: string | null
  due_date: string | null
  paid_at: string | null
  payment_state: 'paid' | 'unpaid' | 'overdue' | 'cancelled'
  cancel_number: string | null
}
interface AutoDoc {
  type: 'appointment' | 'standalone' | 'pass' | 'sale'
  id: number
  date: string | null
  cancelled: boolean
  cancel_number: string | null
  kind: string
  role: string
  number: string | null
  amount_huf: number
  payment_method: string | null
  customer: string | null
  description: string | null
}
interface MissingDoc {
  key: string
  type: string
  date: string
  customer: string | null
  description: string | null
  amount_huf: number
  payment_method: string | null
}
interface NavStatus {
  supported: boolean
  label: string
  level: 'success' | 'pending' | 'info' | 'warning' | 'error'
  messages: string[]
}
interface Listing {
  invoices: { content: Invoice[]; page: PageInfo }
  meta: { invoicing_ready: boolean; document_type: string; receivables: { outstanding_huf: number; outstanding_count: number; overdue_huf: number; overdue_count: number }; has_register: boolean; vat_codes: string[]; default_vat: string }
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`

const data = ref<Listing | null>(null)
type Tab = 'invoices' | 'auto' | 'missing'
const tab = ref<Tab>(['auto', 'missing'].includes(String(route.query.tab)) ? (route.query.tab as Tab) : 'invoices')
const autoDocs = ref<AutoDoc[]>([])
const missing = ref<MissingDoc[]>([])
const nav = ref<Record<string, NavStatus>>({})
const retrying = ref('')
const payment = ref('')
const customer = ref('')
const pageNo = ref(0)
const message = ref('')
const error = ref('')
const showForm = ref(false)
const payingId = ref<number | null>(null)
const items = ref<{ name: string; qty: number; unit_price_huf: number; vat: string }[]>([])
const form = useForm({ customer_name: '', customer_email: '', due_days: null as number | null, already_paid: false, payment_method: 'cash' })
const paid = useForm({ payment_method: 'transfer', paid_date: new Date().toISOString().slice(0, 10), record_in_register: false })

async function load() {
  const params = new URLSearchParams({ page: String(pageNo.value) })
  if (payment.value) params.set('payment', payment.value)
  if (customer.value) params.set('customer', customer.value)
  data.value = await api<Listing>(`${base}/invoices?${params}`)
}
async function loadTab() {
  if (tab.value === 'auto') autoDocs.value = await api<AutoDoc[]>(`${base}/invoices/auto-documents`)
  else if (tab.value === 'missing') missing.value = await api<MissingDoc[]>(`${base}/invoices/missing-documents`)
}
onMounted(() => {
  void load()
  void loadTab()
})
watch(tab, loadTab)

const TYPE_LABEL: Record<string, string> = { appointment: 'Foglalás', standalone: 'Önálló', pass: 'Bérlet / utalvány', sale: 'Termékeladás' }
const docKey = (d: { type: string; id: number }) => `${d.type}:${d.id}`
const pdfUrl = (d: { type: string; id: number }) => `/api/v1${base}/documents/${d.type}/${d.id}/pdf`

async function cancelDoc(d: AutoDoc) {
  const reason = window.prompt('Sztornó indoka (opcionális):')
  if (reason === null) return
  await run(() => api(`${base}/documents/${d.type}/${d.id}/cancel`, { method: 'POST', json: { reason: reason || null } }), 'A bizonylat sztornózva.')
  await loadTab()
}
async function showNav(d: AutoDoc) {
  try {
    nav.value[docKey(d)] = await api<NavStatus>(`${base}/documents/${d.type}/${d.id}/nav-status`)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'A NAV-állapot nem kérdezhető le.'
  }
}
async function retry(m: MissingDoc) {
  retrying.value = m.key
  message.value = ''
  error.value = ''
  try {
    const res = await api<{ number: string | null }>(`${base}/documents/missing/retry`, { method: 'POST', json: { key: m.key } })
    message.value = `A bizonylat kiállítva${res.number ? ' (' + res.number + ')' : ''}.`
    await loadTab()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'A kiállítás nem sikerült.'
  } finally {
    retrying.value = ''
  }
}
const remind = (i: Invoice) => run(() => api(`${base}/invoices/${i.id}/remind`, { method: 'POST' }), 'Az emlékeztető elküldve.')
async function cancelInvoice(i: Invoice) {
  const reason = window.prompt('Sztornó indoka (opcionális):')
  if (reason === null) return
  await run(() => api(`${base}/documents/standalone/${i.id}/cancel`, { method: 'POST', json: { reason: reason || null } }), 'A bizonylat sztornózva.')
}
const NAV_CLS: Record<string, string> = { success: 'text-success', pending: 'text-medium-emphasis', info: 'text-medium-emphasis', warning: 'text-warning', error: 'text-error' }
let timer: ReturnType<typeof setTimeout> | undefined
watch([payment, customer], () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    pageNo.value = 0
    load()
  }, 300)
})

function newInvoice() {
  Object.assign(form.values, { customer_name: '', customer_email: '', due_days: null, already_paid: false, payment_method: 'cash' })
  items.value = [{ name: '', qty: 1, unit_price_huf: 0, vat: '' }]
  showForm.value = true
}
async function issue() {
  message.value = ''
  const v = form.values
  const ok = await form.submit(async () => {
    await api(`${base}/invoices`, {
      method: 'POST',
      json: { customer_name: v.customer_name || null, customer_email: v.customer_email || null, due_days: v.due_days, already_paid: v.already_paid, payment_method: v.payment_method, items: items.value.map((i) => ({ ...i, vat: i.vat || null })) },
    })
  })
  if (ok) {
    showForm.value = false
    message.value = 'A bizonylat kiállítva.'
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
async function markPaid(i: Invoice) {
  const v = paid.values
  const ok = await paid.submit(async () => {
    await api(`${base}/invoices/${i.id}/paid`, { method: 'POST', json: { payment_method: v.payment_method, paid_date: v.paid_date, record_in_register: v.record_in_register } })
  })
  if (ok) {
    payingId.value = null
    message.value = 'Kifizetettnek jelölve.'
    await load()
  }
}
const markUnpaid = (i: Invoice) => run(() => api(`${base}/invoices/${i.id}/unpaid`, { method: 'POST' }), 'A kifizetés visszavonva.')

const STATE: Record<string, { label: string; cls: string }> = {
  paid: { label: 'kifizetve', cls: 'bg-success-soft text-success' },
  unpaid: { label: 'fizetendő', cls: 'bg-surface-variant text-medium-emphasis' },
  overdue: { label: 'lejárt', cls: 'bg-danger-soft text-error' },
  cancelled: { label: 'sztornózva', cls: 'bg-surface-variant text-medium-emphasis' },
}
const total = () => items.value.reduce((s, i) => s + Math.round((i.qty || 0) * (i.unit_price_huf || 0)), 0)
</script>

<template>
  <PageHeader title="Számlák" subtitle="Önálló számlák és nyugták, kintlévőségek.">
    <template #actions>
      <v-btn variant="outlined" :to="`/business/${businessId}/invoicing`">Számlázási beállítások</v-btn>
      <v-btn color="primary" type="button" :disabled="!data?.meta.invoicing_ready" :title="data && !data.meta.invoicing_ready ? 'Előbb állítsd be a számlázást a Számlázási beállításoknál' : undefined" @click="newInvoice" prepend-icon="$plus">Új {{ data?.meta.document_type === 'receipt' ? 'nyugta' : 'számla' }}</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!data" />
  <template v-else>
    <p v-if="!data.meta.invoicing_ready" class="mb-5 rounded-lg bg-warn-soft px-4 py-3 text-body-medium font-weight-medium text-warning">A számlázás még nincs beállítva – kösd össze a számlázódat a Számlázási beállításoknál.</p>

    <nav class="mb-6 d-flex ga-1 border-b bc-soft" aria-label="Bizonylat-nézetek">
      <v-btn variant="text" size="small" density="comfortable" color="primary" v-for="t in ([['invoices', 'Önálló számlák'], ['auto', 'Automatikus bizonylatok'], ['missing', 'Hiányzó bizonylatok']] as const)" :key="t[0]" type="button" :class="tab === t[0] ? 'bc-brand text-primary' : 'bc-transparent text-medium-emphasis'" @click="tab = t[0]" class="mb-npx bb-3 px-4 py-3">
        {{ t[1] }}<span v-if="t[0] === 'missing' && missing.length" class="ms-2 rounded-pill bg-danger-soft px-2 py-1 text-body-small text-error">{{ missing.length }}</span>
      </v-btn>
    </nav>

    <template v-if="tab === 'invoices'">
    <div class="mb-6 d-grid ga-3 cols-sm-2">
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Kintlévőség</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(data.meta.receivables.outstanding_huf) }}</div><div class="text-body-small text-medium-emphasis">{{ data.meta.receivables.outstanding_count }} számla</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Ebből lejárt</div><div class="font-display text-title-large font-weight-bold" :class="data.meta.receivables.overdue_count ? 'text-error' : ''">{{ formatHuf(data.meta.receivables.overdue_huf) }}</div><div class="text-body-small text-medium-emphasis">{{ data.meta.receivables.overdue_count }} számla</div></v-card>
    </div>

    <Modal v-if="showForm" width="860px" @close="showForm = false">
    <form novalidate @submit.prevent="issue">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Új {{ data.meta.document_type === 'receipt' ? 'nyugta' : 'számla' }}</h2>
      <FormMessage :text="form.message.value" />
      <div class="d-grid gc-4 cols-sm-2">
        <v-text-field label="Vevő neve" :error-messages="form.error('customer_name')" :hint="data.meta.document_type === 'receipt' ? 'nyugtán nem kötelező' : undefined" persistent-hint id="cn" v-model="form.values.customer_name" />
        <v-text-field type="email" label="Vevő e-mail" :error-messages="form.error('customer_email')" hint="Ide küldi a számlázó a bizonylatot." persistent-hint id="ce" v-model="form.values.customer_email" />
      </div>
      <h3 class="mb-2 mt-2 font-display text-body-large font-weight-bold">Tételek</h3>
      <div v-for="(it, i) in items" :key="i" class="mb-3 d-grid align-start ga-2 cols-sm-x4ffefb">
        <div><v-text-field density="compact" hide-details label="Megnevezés" v-model="it.name" placeholder="Megnevezés" aria-label="Megnevezés" class="mt-0" /><p v-if="form.error(`items.${i}.name`)" class="mt-1 fs-13 font-weight-medium text-error">{{ form.error(`items.${i}.name`) }}</p></div>
        <div><v-text-field density="compact" hide-details type="number" label="Mennyiség" v-model.number="it.qty" min="0" step="any" aria-label="Mennyiség" class="mt-0" /><p v-if="form.error(`items.${i}.qty`)" class="mt-1 fs-13 font-weight-medium text-error">{{ form.error(`items.${i}.qty`) }}</p></div>
        <v-text-field density="compact" hide-details type="number" label="Bruttó egységár (Ft)" v-model.number="it.unit_price_huf" min="0" aria-label="Bruttó egységár (Ft)" class="mt-0" />
        <v-select density="compact" hide-details label="ÁFA" :items="[{ title: `Alapért. (${data.meta.default_vat})`, value: '' }, ...data.meta.vat_codes.map((c) => ({ title: `${c}`, value: c }))]" v-model="it.vat" aria-label="ÁFA" class="mt-0" />
        <v-btn variant="outlined" type="button" :disabled="items.length === 1" aria-label="Tétel törlése" @click="items.splice(i, 1)">✕</v-btn>
      </div>
      <v-btn variant="outlined" type="button" @click="items.push({ name: '', qty: 1, unit_price_huf: 0, vat: '' })" class="mb-4" prepend-icon="$plus">Tétel</v-btn>
      <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">Összesen (bruttó): <b >{{ formatHuf(total()) }}</b></p>
      <div v-if="data.meta.document_type !== 'receipt'" class="mb-4 d-flex flex-wrap align-end ga-4">
        <v-checkbox v-model="form.values.already_paid" label="Már kifizették" />
        <v-text-field type="number" label="Fizetési határidő (nap)" :error-messages="form.error('due_days')" id="dd" v-model.number="form.values.due_days" min="0" max="365" v-if="!form.values.already_paid" class="w-32 mb-0" />
        <v-select label="Fizetési mód" :error-messages="form.error('payment_method')" id="pm" :items="Object.entries(METHOD_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))" v-model="form.values.payment_method" v-else class="mb-0" />
      </div>
      <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="form.busy.value">Kiállítás</v-btn><v-btn variant="outlined" type="button" @click="showForm = false">Mégse</v-btn></div>
    </form>
    </Modal>

    <div class="mb-5 d-flex flex-wrap align-end ga-3">
      <v-select label="Állapot" :items="[{ title: 'Mind', value: '' }, { title: 'Fizetendő', value: 'unpaid' }, { title: 'Lejárt', value: 'overdue' }, { title: 'Kifizetett', value: 'paid' }]" v-model="payment" class="mt-1 w-44 text-body-medium font-weight-medium" />
      <v-text-field label="Vevő" v-model="customer" class="mt-1 w-52 text-body-medium font-weight-medium" />
    </div>

    <v-card tag="p" v-if="data.invoices.content.length === 0" class="text-medium-emphasis pa-6">Nincs bizonylat.</v-card>
    <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
      <v-card tag="li" v-for="i in data.invoices.content" :key="i.id" class="pa-4">
        <div class="d-flex flex-wrap align-center justify-space-between ga-3">
          <div>
            <b>{{ i.number ?? '(sorszám nélkül)' }}</b>
            <span class="ms-2 text-body-small font-weight-medium text-medium-emphasis">{{ i.kind === 'receipt' ? 'nyugta' : 'számla' }}</span>
            <span class="ms-2 rounded-pill px-2 py-1 text-body-small font-weight-medium" :class="STATE[i.payment_state]?.cls">{{ STATE[i.payment_state]?.label }}</span>
            <div class="text-body-medium text-medium-emphasis">{{ i.customer?.name }} · {{ i.issued_at ? dateOf(i.issued_at) : '' }}{{ i.due_date && i.payment_state !== 'paid' ? ' · határidő: ' + i.due_date : '' }}</div>
          </div>
          <div class="d-flex flex-wrap align-center ga-4 text-body-medium font-weight-medium">
            <b class="text-body-large">{{ formatHuf(i.total_huf) }}</b>
            <a :href="`/api/v1${base}/invoices/${i.id}/pdf`" target="_blank" rel="noopener" class="text-primary text-decoration-none">PDF</a>
            <template v-if="i.payment_state !== 'cancelled'">
              <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="i.payment_state !== 'paid' && i.customer?.email" type="button" @click="remind(i)">Emlékeztető</v-btn>
              <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="cancelInvoice(i)">Sztornó</v-btn>
              <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="i.payment_state === 'paid'" type="button" @click="markUnpaid(i)">Visszavonás</v-btn>
              <v-btn variant="text" size="small" density="comfortable" color="primary" v-else type="button" @click="payingId = payingId === i.id ? null : i.id">Kifizetve</v-btn>
            </template>
          </div>
        </div>
        <form v-if="payingId === i.id" class="mt-4 d-flex flex-wrap align-end ga-3 border-t bc-soft pt-4" novalidate @submit.prevent="markPaid(i)">
          <FormMessage :text="paid.message.value || paid.error('invoice')" />
          <v-select label="Fizetési mód" id="pm2" :items="Object.entries(METHOD_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))" v-model="paid.values.payment_method" class="mb-0" />
          <v-text-field type="date" label="Dátum" :error-messages="paid.error('paid_date')" id="pd" v-model="paid.values.paid_date" class="mb-0" />
          <v-checkbox v-model="paid.values.record_in_register" v-if="data.meta.has_register" label="Pénztári tétel is" class="mb-2" />
          <v-btn color="primary" type="submit" :disabled="paid.busy.value">Mentés</v-btn>
        </form>
      </v-card>
    </ul>
    <Pagination v-if="data.invoices.page.totalPages > 1" :page="pageNo" :total-pages="data.invoices.page.totalPages" :total-elements="data.invoices.page.totalElements" label="bizonylat" @change="pageNo = $event; load()" />
    </template>

    <template v-else-if="tab === 'auto'">
      <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">A foglalásokról, bérletekről és termékeladásokról automatikusan kiállított bizonylatok (a legutóbbi 100).</p>
      <v-card tag="p" v-if="autoDocs.length === 0" class="text-medium-emphasis pa-6">Még nincs automatikus bizonylat.</v-card>
      <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
        <v-card tag="li" v-for="d in autoDocs" :key="docKey(d)" class="pa-4">
          <div class="d-flex flex-wrap align-center justify-space-between ga-3">
            <div>
              <b>{{ d.number ?? '(sorszám nélkül)' }}</b>
              <span class="ms-2 text-body-small font-weight-medium text-medium-emphasis">{{ TYPE_LABEL[d.type] }} · {{ d.kind === 'receipt' ? 'nyugta' : 'számla' }}{{ d.role === 'deposit' ? ' (előleg)' : d.role === 'final' ? ' (végszámla)' : '' }}</span>
              <span v-if="d.cancelled" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">sztornózva{{ d.cancel_number ? ' (' + d.cancel_number + ')' : '' }}</span>
              <div class="text-body-medium text-medium-emphasis">{{ d.customer }} · {{ d.description }} · {{ d.date ? dateOf(d.date) : '' }}</div>
            </div>
            <div class="d-flex flex-wrap align-center ga-4 text-body-medium font-weight-medium">
              <b class="text-body-large">{{ formatHuf(d.amount_huf) }}</b>
              <a :href="pdfUrl(d)" target="_blank" rel="noopener" class="text-primary text-decoration-none">PDF</a>
              <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="showNav(d)">NAV</v-btn>
              <v-btn variant="text" size="small" density="comfortable" color="error" v-if="!d.cancelled" type="button" @click="cancelDoc(d)">Sztornó</v-btn>
            </div>
          </div>
          <p v-if="nav[docKey(d)]" class="mb-0 mt-3 border-t bc-soft pt-3 text-body-medium font-weight-medium" :class="NAV_CLS[nav[docKey(d)]!.level]">
            {{ nav[docKey(d)]!.label }}
            <span v-for="m in nav[docKey(d)]!.messages" :key="m" class="d-block font-weight-regular">{{ m }}</span>
          </p>
        </v-card>
      </ul>
    </template>

    <template v-else>
      <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">Átvett pénz, amiről az utolsó 60 napban nem készült számla vagy nyugta. Javítsd a számlázási beállításokat, majd állítsd ki a tételeket.</p>
      <v-card tag="p" v-if="missing.length === 0" class="text-medium-emphasis pa-6">Nincs hiányzó bizonylat. 🎉</v-card>
      <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
        <v-card tag="li" v-for="m in missing" :key="m.key" class="pa-4">
          <div class="d-flex flex-wrap align-center justify-space-between ga-3">
            <div>
              <b>{{ m.description }}</b>
              <span class="ms-2 text-body-small font-weight-medium text-medium-emphasis">{{ TYPE_LABEL[m.type] }}</span>
              <div class="text-body-medium text-medium-emphasis">{{ m.customer }} · {{ dateOf(m.date) }}{{ m.payment_method ? ' · ' + (METHOD_LABEL[m.payment_method] ?? m.payment_method) : '' }}</div>
            </div>
            <div class="d-flex align-center ga-4 text-body-medium font-weight-medium">
              <b class="text-body-large">{{ formatHuf(m.amount_huf) }}</b>
              <v-btn color="primary" size="small" type="button" :disabled="retrying === m.key" @click="retry(m)" class="text-body-medium">Kiállítás</v-btn>
            </div>
          </div>
        </v-card>
      </ul>
    </template>
  </template>
</template>
