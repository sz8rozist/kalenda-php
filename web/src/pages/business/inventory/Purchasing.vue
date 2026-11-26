<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { ORDER_STATUS, type Product, type PurchaseOrder, type Supplier } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface Line { product_id: number | null; description: string; quantity: number; unit_cost_huf: number }

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`

const tab = ref<'orders' | 'suppliers'>('orders')
const orders = ref<PurchaseOrder[]>([])
const suppliers = ref<Supplier[]>([])
const products = ref<Product[]>([])
const message = ref('')
const error = ref('')

// Beszállító-űrlap
const showSupplier = ref(false)
const supplierId = ref<number | null>(null)
const sform = useForm({ name: '', contact_name: '', email: '', phone: '', tax_number: '', note: '', is_active: true })

// Rendelés-űrlap
const showOrder = ref(false)
const orderId = ref<number | null>(null)
const oform = useForm({ supplier_id: null as number | null, expected_date: '', note: '' })
const lines = ref<Line[]>([])
const receiving = ref<PurchaseOrder | null>(null)
const received = ref<Record<number, number>>({})

const total = computed(() => lines.value.reduce((s, l) => s + (l.quantity || 0) * (l.unit_cost_huf || 0), 0))

async function load() {
  suppliers.value = await api<Supplier[]>(`${base}/suppliers`)
  orders.value = (await api<{ content: PurchaseOrder[] }>(`${base}/purchase-orders?size=50`)).content
}
onMounted(async () => {
  await load()
  products.value = (await api<{ products: { content: Product[] } }>(`${base}/products?size=100`)).products.content
})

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

// ── Beszállítók
function newSupplier() {
  supplierId.value = null
  Object.assign(sform.values, { name: '', contact_name: '', email: '', phone: '', tax_number: '', note: '', is_active: true })
  showSupplier.value = true
}
function editSupplier(s: Supplier) {
  supplierId.value = s.id
  Object.assign(sform.values, { name: s.name, contact_name: s.contact_name ?? '', email: s.email ?? '', phone: s.phone ?? '', tax_number: s.tax_number ?? '', note: s.note ?? '', is_active: s.is_active })
  showSupplier.value = true
}
async function saveSupplier() {
  const v = sform.values
  const ok = await sform.submit(async () => {
    await api(supplierId.value ? `${base}/suppliers/${supplierId.value}` : `${base}/suppliers`, {
      method: supplierId.value ? 'PATCH' : 'POST',
      json: { name: v.name, contact_name: v.contact_name || null, email: v.email || null, phone: v.phone || null, tax_number: v.tax_number || null, note: v.note || null, is_active: v.is_active },
    })
  })
  if (ok) {
    showSupplier.value = false
    message.value = 'A beszállító mentve.'
    await load()
  }
}
const removeSupplier = (s: Supplier) => (window.confirm(`Törlöd: ${s.name}?`) ? run(() => api(`${base}/suppliers/${s.id}`, { method: 'DELETE' }), 'Kész (rendelésekkel rendelkező beszállító csak inaktiválódik).') : undefined)

// ── Rendelések
function newOrder() {
  orderId.value = null
  Object.assign(oform.values, { supplier_id: suppliers.value.find((s) => s.is_active)?.id ?? null, expected_date: '', note: '' })
  lines.value = [{ product_id: null, description: '', quantity: 1, unit_cost_huf: 0 }]
  showOrder.value = true
}
function editOrder(o: PurchaseOrder) {
  orderId.value = o.id
  Object.assign(oform.values, { supplier_id: o.supplier?.id ?? null, expected_date: o.expected_date ?? '', note: o.note ?? '' })
  lines.value = o.items.map((i) => ({ product_id: i.product_id, description: i.description, quantity: i.quantity, unit_cost_huf: i.unit_cost_huf }))
  showOrder.value = true
}
async function suggest() {
  if (!oform.values.supplier_id) return
  const s = await api<Line[]>(`${base}/suppliers/${oform.values.supplier_id}/suggestions`)
  if (s.length) lines.value = s.map((x) => ({ ...x }))
  else message.value = 'Nincs alacsony készletű termék ennél a beszállítónál.'
}
function pickProduct(l: Line) {
  const p = products.value.find((x) => x.id === l.product_id)
  if (p) {
    l.description = p.name
    l.unit_cost_huf = p.cost_price_huf ?? l.unit_cost_huf
  }
}
async function saveOrder() {
  const v = oform.values
  const ok = await oform.submit(async () => {
    await api(orderId.value ? `${base}/purchase-orders/${orderId.value}` : `${base}/purchase-orders`, {
      method: orderId.value ? 'PATCH' : 'POST',
      json: { supplier_id: v.supplier_id, expected_date: v.expected_date || null, note: v.note || null, items: lines.value },
    })
  })
  if (ok) {
    showOrder.value = false
    message.value = 'A rendelés mentve.'
    await load()
  }
}
const markOrdered = (o: PurchaseOrder) => run(() => api(`${base}/purchase-orders/${o.id}/ordered`, { method: 'POST' }), 'Megrendelve.')
const cancelOrder = (o: PurchaseOrder) => (window.confirm(`Sztornózod: ${o.number}?`) ? run(() => api(`${base}/purchase-orders/${o.id}/cancel`, { method: 'POST' }), 'Sztornózva.') : undefined)
function startReceive(o: PurchaseOrder) {
  receiving.value = o
  received.value = Object.fromEntries(o.items.map((i) => [i.id, i.quantity]))
}
async function confirmReceive() {
  if (!receiving.value) return
  const o = receiving.value
  await run(() => api(`${base}/purchase-orders/${o.id}/receive`, { method: 'POST', json: { received: received.value } }), 'Bevételezve – a készlet nőtt.')
  receiving.value = null
}
</script>

<template>
  <PageHeader title="Beszerzés" subtitle="Beszállítók és beszerzési rendelések – bevételezéskor nő a készlet.">
    <template #actions>
      <button v-if="tab === 'orders'" type="button" class="btn-primary" :disabled="!suppliers.length" :title="!suppliers.length ? 'Előbb vegyél fel egy beszállítót a Beszállítók fülön' : undefined" @click="newOrder">Új rendelés</button>
      <button v-else type="button" class="btn-primary" @click="newSupplier">Új beszállító</button>
    </template>
  </PageHeader>

  <nav class="mb-5 flex gap-1 border-b border-line-soft">
    <button v-for="t in [{ k: 'orders', l: 'Rendelések' }, { k: 'suppliers', l: 'Beszállítók' }] as const" :key="t.k" type="button" class="-mb-px cursor-pointer border-0 border-b-[3px] bg-transparent px-4 py-2.5 text-sm font-semibold" :class="tab === t.k ? 'border-brand text-brand' : 'border-transparent text-muted'" @click="tab = t.k">{{ t.l }}</button>
  </nav>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <!-- Beszállítók -->
  <template v-if="tab === 'suppliers'">
    <Modal v-if="showSupplier" width="640px" @close="showSupplier = false">
    <form novalidate @submit.prevent="saveSupplier">
      <FormMessage :text="sform.message.value" />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <FormField label="Név" for="sn" :error="sform.error('name')"><input id="sn" v-model="sform.values.name" class="input" /></FormField>
        <FormField label="Kapcsolattartó" for="sc" :error="sform.error('contact_name')"><input id="sc" v-model="sform.values.contact_name" class="input" /></FormField>
        <FormField label="E-mail" for="se" :error="sform.error('email')"><input id="se" v-model="sform.values.email" class="input" type="email" /></FormField>
        <FormField label="Telefon" for="sp" :error="sform.error('phone')"><input id="sp" v-model="sform.values.phone" class="input" /></FormField>
        <FormField label="Adószám" for="st" :error="sform.error('tax_number')"><input id="st" v-model="sform.values.tax_number" class="input" /></FormField>
        <FormField label="Megjegyzés" for="so" :error="sform.error('note')"><input id="so" v-model="sform.values.note" class="input" /></FormField>
      </div>
      <label class="mb-5 flex items-center gap-2 text-sm"><input v-model="sform.values.is_active" type="checkbox" class="size-[18px] accent-brand" /> Aktív</label>
      <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="sform.busy.value">Mentés</button><button type="button" class="btn-ghost" @click="showSupplier = false">Mégse</button></div>
    </form>
    </Modal>
    <p v-if="suppliers.length === 0" class="card text-muted">Még nincs beszállító.</p>
    <ul v-else class="m-0 grid list-none gap-3 p-0">
      <li v-for="s in suppliers" :key="s.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4" :class="{ 'opacity-60': !s.is_active }">
        <div>
          <b>{{ s.name }}</b><span v-if="!s.is_active" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">inaktív</span>
          <div class="text-sm text-muted">{{ [s.contact_name, s.email, s.phone].filter(Boolean).join(' · ') }} · {{ s.products_count ?? 0 }} termék · {{ s.purchase_orders_count ?? 0 }} rendelés</div>
        </div>
        <div class="flex gap-4 text-sm font-semibold">
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="editSupplier(s)">Szerkesztés</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="removeSupplier(s)">Törlés</button>
        </div>
      </li>
    </ul>
  </template>

  <!-- Rendelések -->
  <template v-else>
    <Modal v-if="showOrder" width="860px" @close="showOrder = false">
    <form novalidate @submit.prevent="saveOrder">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">{{ orderId ? 'Rendelés szerkesztése' : 'Új rendelés' }}</h2>
      <FormMessage :text="oform.message.value || oform.error('order')" />
      <div class="grid gap-x-4 sm:grid-cols-3">
        <FormField label="Beszállító" for="osup" :error="oform.error('supplier_id')">
          <select id="osup" v-model="oform.values.supplier_id" class="input"><option v-for="s in suppliers.filter((x) => x.is_active)" :key="s.id" :value="s.id">{{ s.name }}</option></select>
        </FormField>
        <FormField label="Várható érkezés" for="oexp" :error="oform.error('expected_date')"><input id="oexp" v-model="oform.values.expected_date" class="input" type="date" /></FormField>
        <FormField label="Megjegyzés" for="onote" :error="oform.error('note')"><input id="onote" v-model="oform.values.note" class="input" /></FormField>
      </div>
      <div class="mb-3 flex items-center justify-between"><h3 class="m-0 font-display text-base font-bold">Tételek</h3><button type="button" class="btn-ghost" @click="suggest">Javaslat az alacsony készletből</button></div>
      <div v-for="(l, i) in lines" :key="i" class="mb-3 grid items-start gap-2 sm:grid-cols-[1.2fr_1.6fr_90px_120px_auto]">
        <select v-model="l.product_id" class="input" aria-label="Termék" @change="pickProduct(l)"><option :value="null">Szabad tétel</option><option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option></select>
        <div><input v-model="l.description" class="input" placeholder="Megnevezés" aria-label="Megnevezés" /><p v-if="oform.error(`items.${i}.description`)" class="mt-1 text-[13px] font-semibold text-danger">{{ oform.error(`items.${i}.description`) }}</p></div>
        <div><input v-model.number="l.quantity" class="input" type="number" min="1" aria-label="Mennyiség" /><p v-if="oform.error(`items.${i}.quantity`)" class="mt-1 text-[13px] font-semibold text-danger">{{ oform.error(`items.${i}.quantity`) }}</p></div>
        <input v-model.number="l.unit_cost_huf" class="input" type="number" min="0" aria-label="Egységár (Ft)" />
        <button type="button" class="btn-ghost" :disabled="lines.length === 1" aria-label="Tétel törlése" @click="lines.splice(i, 1)">✕</button>
      </div>
      <button type="button" class="btn-ghost mb-4" @click="lines.push({ product_id: null, description: '', quantity: 1, unit_cost_huf: 0 })">+ Tétel</button>
      <p class="mb-4 mt-0 text-sm text-muted">Összesen: <b class="text-ink">{{ formatHuf(total) }}</b></p>
      <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="oform.busy.value">Mentés</button><button type="button" class="btn-ghost" @click="showOrder = false">Mégse</button></div>
    </form>
    </Modal>

    <div v-if="receiving" class="card mb-6 max-w-[640px]">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Bevételezés – {{ receiving.number }}</h2>
      <p class="mt-0 text-sm text-muted">Add meg a ténylegesen kapott mennyiséget; a készlet ennyivel nő, és az összeg anyagköltség-kiadásként is rögzül.</p>
      <div v-for="i in receiving.items" :key="i.id" class="mb-2 flex items-center justify-between gap-3 text-sm"><span>{{ i.description }} <span class="text-muted">(rendelt: {{ i.quantity }})</span></span><input v-model.number="received[i.id]" class="input !w-24" type="number" min="0" /></div>
      <div class="mt-4 flex gap-3"><button type="button" class="btn-primary" @click="confirmReceive">Bevételezés</button><button type="button" class="btn-ghost" @click="receiving = null">Mégse</button></div>
    </div>

    <p v-if="orders.length === 0" class="card text-muted">Még nincs rendelés.</p>
    <ul v-else class="m-0 grid list-none gap-3 p-0">
      <li v-for="o in orders" :key="o.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4">
        <div>
          <b>{{ o.number }}</b> <span class="text-muted">· {{ o.supplier?.name }}</span>
          <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold" :class="o.status === 'received' ? 'bg-ok-soft text-ok' : o.status === 'cancelled' ? 'bg-danger-soft text-danger' : 'bg-surface-2 text-muted'">{{ ORDER_STATUS[o.status] }}</span>
          <div class="text-sm text-muted">{{ o.items.length }} tétel · {{ formatHuf(o.total_huf) }}{{ o.expected_date ? ' · érkezés: ' + o.expected_date : '' }}</div>
        </div>
        <div v-if="o.status === 'draft' || o.status === 'ordered'" class="flex flex-wrap gap-4 text-sm font-semibold">
          <button v-if="o.status === 'draft'" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="markOrdered(o)">Megrendelve</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="startReceive(o)">Bevételezés</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="editOrder(o)">Szerkesztés</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="cancelOrder(o)">Sztornó</button>
        </div>
      </li>
    </ul>
  </template>
</template>
