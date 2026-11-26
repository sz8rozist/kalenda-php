<script setup lang="ts">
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
interface Listing {
  invoices: { content: Invoice[]; page: PageInfo }
  meta: { invoicing_ready: boolean; document_type: string; receivables: { outstanding_huf: number; outstanding_count: number; overdue_huf: number; overdue_count: number }; has_register: boolean; vat_codes: string[]; default_vat: string }
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`

const data = ref<Listing | null>(null)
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
onMounted(load)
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
      <button type="button" class="btn-primary" :disabled="!data?.meta.invoicing_ready" @click="newInvoice">Új {{ data?.meta.document_type === 'receipt' ? 'nyugta' : 'számla' }}</button>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <p v-if="!data" class="text-muted">Betöltés…</p>
  <template v-else>
    <p v-if="!data.meta.invoicing_ready" class="mb-5 rounded-xl bg-warn-soft px-4 py-3 text-sm font-semibold text-warn">A számlázás még nincs beállítva – kösd össze a számlázódat a Számlázási beállításoknál.</p>

    <div class="mb-6 grid gap-3 sm:grid-cols-2">
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Kintlévőség</div><div class="font-display text-xl font-extrabold">{{ formatHuf(data.meta.receivables.outstanding_huf) }}</div><div class="text-xs text-muted">{{ data.meta.receivables.outstanding_count }} számla</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Ebből lejárt</div><div class="font-display text-xl font-extrabold" :class="data.meta.receivables.overdue_count ? 'text-danger' : ''">{{ formatHuf(data.meta.receivables.overdue_huf) }}</div><div class="text-xs text-muted">{{ data.meta.receivables.overdue_count }} számla</div></div>
    </div>

    <form v-if="showForm" class="card mb-6 max-w-[860px]" novalidate @submit.prevent="issue">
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
</template>
