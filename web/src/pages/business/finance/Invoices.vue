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
const NAV_CLS: Record<string, string> = { success: 'text-ok', pending: 'text-muted', info: 'text-muted', warning: 'text-warn', error: 'text-danger' }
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
  paid: { label: 'kifizetve', cls: 'bg-ok-soft text-ok' },
  unpaid: { label: 'fizetendő', cls: 'bg-surface-2 text-muted' },
  overdue: { label: 'lejárt', cls: 'bg-danger-soft text-danger' },
  cancelled: { label: 'sztornózva', cls: 'bg-surface-2 text-muted' },
}
const total = () => items.value.reduce((s, i) => s + Math.round((i.qty || 0) * (i.unit_price_huf || 0)), 0)
</script>

<template>
  <PageHeader title="Számlák" subtitle="Önálló számlák és nyugták, kintlévőségek.">
    <template #actions>
      <RouterLink :to="`/business/${businessId}/invoicing`" class="btn-ghost no-underline">Számlázási beállítások</RouterLink>
      <button type="button" class="btn-primary" :disabled="!data?.meta.invoicing_ready" :title="data && !data.meta.invoicing_ready ? 'Előbb állítsd be a számlázást a Számlázási beállításoknál' : undefined" @click="newInvoice">Új {{ data?.meta.document_type === 'receipt' ? 'nyugta' : 'számla' }}</button>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!data" />
  <template v-else>
    <p v-if="!data.meta.invoicing_ready" class="mb-5 rounded-xl bg-warn-soft px-4 py-3 text-sm font-semibold text-warn">A számlázás még nincs beállítva – kösd össze a számlázódat a Számlázási beállításoknál.</p>

    <nav class="mb-6 flex gap-1 border-b border-line-soft" aria-label="Bizonylat-nézetek">
      <button v-for="t in ([['invoices', 'Önálló számlák'], ['auto', 'Automatikus bizonylatok'], ['missing', 'Hiányzó bizonylatok']] as const)" :key="t[0]" type="button"
        class="-mb-px cursor-pointer border-0 border-b-[3px] bg-transparent px-4 py-2.5 text-sm font-semibold" :class="tab === t[0] ? 'border-brand text-brand' : 'border-transparent text-muted'" @click="tab = t[0]">
        {{ t[1] }}<span v-if="t[0] === 'missing' && missing.length" class="ml-1.5 rounded-full bg-danger-soft px-2 py-0.5 text-xs text-danger">{{ missing.length }}</span>
      </button>
    </nav>

    <template v-if="tab === 'invoices'">
    <div class="mb-6 grid gap-3 sm:grid-cols-2">
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Kintlévőség</div><div class="font-display text-xl font-extrabold">{{ formatHuf(data.meta.receivables.outstanding_huf) }}</div><div class="text-xs text-muted">{{ data.meta.receivables.outstanding_count }} számla</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Ebből lejárt</div><div class="font-display text-xl font-extrabold" :class="data.meta.receivables.overdue_count ? 'text-danger' : ''">{{ formatHuf(data.meta.receivables.overdue_huf) }}</div><div class="text-xs text-muted">{{ data.meta.receivables.overdue_count }} számla</div></div>
    </div>

    <Modal v-if="showForm" width="860px" @close="showForm = false">
    <form novalidate @submit.prevent="issue">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Új {{ data.meta.document_type === 'receipt' ? 'nyugta' : 'számla' }}</h2>
      <FormMessage :text="form.message.value" />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <FormField label="Vevő neve" for="cn" :error="form.error('customer_name')" :hint="data.meta.document_type === 'receipt' ? 'nyugtán nem kötelező' : undefined"><input id="cn" v-model="form.values.customer_name" class="input" /></FormField>
        <FormField label="Vevő e-mail" for="ce" :error="form.error('customer_email')" hint="Ide küldi a számlázó a bizonylatot."><input id="ce" v-model="form.values.customer_email" class="input" type="email" /></FormField>
      </div>
      <h3 class="mb-2 mt-2 font-display text-base font-bold">Tételek</h3>
      <div v-for="(it, i) in items" :key="i" class="mb-3 grid items-start gap-2 sm:grid-cols-[2fr_80px_130px_100px_auto]">
        <div><input v-model="it.name" class="input" placeholder="Megnevezés" aria-label="Megnevezés" /><p v-if="form.error(`items.${i}.name`)" class="mt-1 text-[13px] font-semibold text-danger">{{ form.error(`items.${i}.name`) }}</p></div>
        <div><input v-model.number="it.qty" class="input" type="number" min="0" step="any" aria-label="Mennyiség" /><p v-if="form.error(`items.${i}.qty`)" class="mt-1 text-[13px] font-semibold text-danger">{{ form.error(`items.${i}.qty`) }}</p></div>
        <input v-model.number="it.unit_price_huf" class="input" type="number" min="0" aria-label="Bruttó egységár (Ft)" />
        <select v-model="it.vat" class="input" aria-label="ÁFA"><option value="">Alapért. ({{ data.meta.default_vat }})</option><option v-for="c in data.meta.vat_codes" :key="c" :value="c">{{ c }}</option></select>
        <button type="button" class="btn-ghost" :disabled="items.length === 1" aria-label="Tétel törlése" @click="items.splice(i, 1)">✕</button>
      </div>
      <button type="button" class="btn-ghost mb-4" @click="items.push({ name: '', qty: 1, unit_price_huf: 0, vat: '' })">+ Tétel</button>
      <p class="mb-4 mt-0 text-sm text-muted">Összesen (bruttó): <b class="text-ink">{{ formatHuf(total()) }}</b></p>
      <div v-if="data.meta.document_type !== 'receipt'" class="mb-4 flex flex-wrap items-end gap-4">
        <label class="flex items-center gap-2 text-sm"><input v-model="form.values.already_paid" type="checkbox" class="size-[18px] accent-brand" /> Már kifizették</label>
        <FormField v-if="!form.values.already_paid" class="!mb-0" label="Fizetési határidő (nap)" for="dd" :error="form.error('due_days')"><input id="dd" v-model.number="form.values.due_days" class="input !w-32" type="number" min="0" max="365" /></FormField>
        <FormField v-else class="!mb-0" label="Fizetési mód" for="pm" :error="form.error('payment_method')"><select id="pm" v-model="form.values.payment_method" class="input"><option v-for="(l, k) in METHOD_LABEL" :key="k" :value="k">{{ l }}</option></select></FormField>
      </div>
      <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="form.busy.value">Kiállítás</button><button type="button" class="btn-ghost" @click="showForm = false">Mégse</button></div>
    </form>
    </Modal>

    <div class="mb-5 flex flex-wrap items-end gap-3">
      <label class="text-sm font-semibold">Állapot<select v-model="payment" class="input mt-1 !w-44"><option value="">Mind</option><option value="unpaid">Fizetendő</option><option value="overdue">Lejárt</option><option value="paid">Kifizetett</option></select></label>
      <label class="text-sm font-semibold">Vevő<input v-model="customer" class="input mt-1 !w-52" /></label>
    </div>

    <p v-if="data.invoices.content.length === 0" class="card text-muted">Nincs bizonylat.</p>
    <ul v-else class="m-0 grid list-none gap-3 p-0">
      <li v-for="i in data.invoices.content" :key="i.id" class="card !p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <b>{{ i.number ?? '(sorszám nélkül)' }}</b>
            <span class="ml-2 text-xs font-semibold text-muted">{{ i.kind === 'receipt' ? 'nyugta' : 'számla' }}</span>
            <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATE[i.payment_state]?.cls">{{ STATE[i.payment_state]?.label }}</span>
            <div class="text-sm text-muted">{{ i.customer?.name }} · {{ i.issued_at ? dateOf(i.issued_at) : '' }}{{ i.due_date && i.payment_state !== 'paid' ? ' · határidő: ' + i.due_date : '' }}</div>
          </div>
          <div class="flex flex-wrap items-center gap-4 text-sm font-semibold">
            <b class="text-base">{{ formatHuf(i.total_huf) }}</b>
            <a :href="`/api/v1${base}/invoices/${i.id}/pdf`" target="_blank" rel="noopener" class="text-brand no-underline">PDF</a>
            <template v-if="i.payment_state !== 'cancelled'">
              <button v-if="i.payment_state !== 'paid' && i.customer?.email" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="remind(i)">Emlékeztető</button>
              <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="cancelInvoice(i)">Sztornó</button>
              <button v-if="i.payment_state === 'paid'" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="markUnpaid(i)">Visszavonás</button>
              <button v-else type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="payingId = payingId === i.id ? null : i.id">Kifizetve</button>
            </template>
          </div>
        </div>
        <form v-if="payingId === i.id" class="mt-4 flex flex-wrap items-end gap-3 border-t border-line-soft pt-4" novalidate @submit.prevent="markPaid(i)">
          <FormMessage :text="paid.message.value || paid.error('invoice')" />
          <FormField class="!mb-0" label="Fizetési mód" for="pm2"><select id="pm2" v-model="paid.values.payment_method" class="input"><option v-for="(l, k) in METHOD_LABEL" :key="k" :value="k">{{ l }}</option></select></FormField>
          <FormField class="!mb-0" label="Dátum" for="pd" :error="paid.error('paid_date')"><input id="pd" v-model="paid.values.paid_date" class="input" type="date" /></FormField>
          <label v-if="data.meta.has_register" class="mb-2 flex items-center gap-2 text-sm"><input v-model="paid.values.record_in_register" type="checkbox" class="size-[18px] accent-brand" /> Pénztári tétel is</label>
          <button type="submit" class="btn-primary" :disabled="paid.busy.value">Mentés</button>
        </form>
      </li>
    </ul>
    <div v-if="data.invoices.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
      <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
      <span class="text-muted">{{ data.invoices.page.number + 1 }} / {{ data.invoices.page.totalPages }}</span>
      <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= data.invoices.page.totalPages" @click="pageNo++; load()">Következő →</button>
    </div>
    </template>

    <template v-else-if="tab === 'auto'">
      <p class="mb-4 mt-0 text-sm text-muted">A foglalásokról, bérletekről és termékeladásokról automatikusan kiállított bizonylatok (a legutóbbi 100).</p>
      <p v-if="autoDocs.length === 0" class="card text-muted">Még nincs automatikus bizonylat.</p>
      <ul v-else class="m-0 grid list-none gap-3 p-0">
        <li v-for="d in autoDocs" :key="docKey(d)" class="card !p-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <b>{{ d.number ?? '(sorszám nélkül)' }}</b>
              <span class="ml-2 text-xs font-semibold text-muted">{{ TYPE_LABEL[d.type] }} · {{ d.kind === 'receipt' ? 'nyugta' : 'számla' }}{{ d.role === 'deposit' ? ' (előleg)' : d.role === 'final' ? ' (végszámla)' : '' }}</span>
              <span v-if="d.cancelled" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">sztornózva{{ d.cancel_number ? ' (' + d.cancel_number + ')' : '' }}</span>
              <div class="text-sm text-muted">{{ d.customer }} · {{ d.description }} · {{ d.date ? dateOf(d.date) : '' }}</div>
            </div>
            <div class="flex flex-wrap items-center gap-4 text-sm font-semibold">
              <b class="text-base">{{ formatHuf(d.amount_huf) }}</b>
              <a :href="pdfUrl(d)" target="_blank" rel="noopener" class="text-brand no-underline">PDF</a>
              <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="showNav(d)">NAV</button>
              <button v-if="!d.cancelled" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="cancelDoc(d)">Sztornó</button>
            </div>
          </div>
          <p v-if="nav[docKey(d)]" class="mb-0 mt-3 border-t border-line-soft pt-3 text-sm font-semibold" :class="NAV_CLS[nav[docKey(d)]!.level]">
            {{ nav[docKey(d)]!.label }}
            <span v-for="m in nav[docKey(d)]!.messages" :key="m" class="block font-normal">{{ m }}</span>
          </p>
        </li>
      </ul>
    </template>

    <template v-else>
      <p class="mb-4 mt-0 text-sm text-muted">Átvett pénz, amiről az utolsó 60 napban nem készült számla vagy nyugta. Javítsd a számlázási beállításokat, majd állítsd ki a tételeket.</p>
      <p v-if="missing.length === 0" class="card text-muted">Nincs hiányzó bizonylat. 🎉</p>
      <ul v-else class="m-0 grid list-none gap-3 p-0">
        <li v-for="m in missing" :key="m.key" class="card !p-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <b>{{ m.description }}</b>
              <span class="ml-2 text-xs font-semibold text-muted">{{ TYPE_LABEL[m.type] }}</span>
              <div class="text-sm text-muted">{{ m.customer }} · {{ dateOf(m.date) }}{{ m.payment_method ? ' · ' + (METHOD_LABEL[m.payment_method] ?? m.payment_method) : '' }}</div>
            </div>
            <div class="flex items-center gap-4 text-sm font-semibold">
              <b class="text-base">{{ formatHuf(m.amount_huf) }}</b>
              <button type="button" class="btn-primary !h-9 !px-4 !text-sm" :disabled="retrying === m.key" @click="retry(m)">Kiállítás</button>
            </div>
          </div>
        </li>
      </ul>
    </template>
  </template>
</template>
