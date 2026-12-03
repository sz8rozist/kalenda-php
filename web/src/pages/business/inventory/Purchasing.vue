<script setup lang="ts">
import Modal from '@/components/Modal.vue'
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
      <v-btn color="primary" v-if="tab === 'orders'" type="button" :disabled="!suppliers.length" :title="!suppliers.length ? 'Előbb vegyél fel egy beszállítót a Beszállítók fülön' : undefined" @click="newOrder" prepend-icon="$plus">Új rendelés</v-btn>
      <v-btn color="primary" v-else type="button" @click="newSupplier" prepend-icon="$plus">Új beszállító</v-btn>
    </template>
  </PageHeader>

  <nav class="mb-5 d-flex ga-1 border-b bc-soft">
    <v-btn variant="text" size="small" density="comfortable" color="primary" v-for="t in [{ k: 'orders', l: 'Rendelések' }, { k: 'suppliers', l: 'Beszállítók' }] as const" :key="t.k" type="button" :class="tab === t.k ? 'bc-brand text-primary' : 'bc-transparent text-medium-emphasis'" @click="tab = t.k" class="mb-npx bb-3 px-4 py-3">{{ t.l }}</v-btn>
  </nav>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <!-- Beszállítók -->
  <template v-if="tab === 'suppliers'">
    <Modal v-if="showSupplier" width="640px" @close="showSupplier = false">
    <form novalidate @submit.prevent="saveSupplier">
      <FormMessage :text="sform.message.value" />
      <div class="d-grid gc-4 cols-sm-2">
        <v-text-field label="Név" :error-messages="sform.error('name')" id="sn" v-model="sform.values.name" />
        <v-text-field label="Kapcsolattartó" :error-messages="sform.error('contact_name')" id="sc" v-model="sform.values.contact_name" />
        <v-text-field type="email" label="E-mail" :error-messages="sform.error('email')" id="se" v-model="sform.values.email" />
        <v-text-field label="Telefon" :error-messages="sform.error('phone')" id="sp" v-model="sform.values.phone" />
        <v-text-field label="Adószám" :error-messages="sform.error('tax_number')" id="st" v-model="sform.values.tax_number" />
        <v-text-field label="Megjegyzés" :error-messages="sform.error('note')" id="so" v-model="sform.values.note" />
      </div>
      <v-checkbox v-model="sform.values.is_active" label="Aktív" class="mb-5" />
      <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="sform.busy.value">Mentés</v-btn><v-btn variant="outlined" type="button" @click="showSupplier = false">Mégse</v-btn></div>
    </form>
    </Modal>
    <v-card tag="p" v-if="suppliers.length === 0" class="text-medium-emphasis pa-6">Még nincs beszállító.</v-card>
    <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
      <v-card tag="li" v-for="s in suppliers" :key="s.id" :class="{ 'op-60': !s.is_active }" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
        <div>
          <b>{{ s.name }}</b><span v-if="!s.is_active" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">inaktív</span>
          <div class="text-body-medium text-medium-emphasis">{{ [s.contact_name, s.email, s.phone].filter(Boolean).join(' · ') }} · {{ s.products_count ?? 0 }} termék · {{ s.purchase_orders_count ?? 0 }} rendelés</div>
        </div>
        <div class="d-flex ga-4 text-body-medium font-weight-medium">
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="editSupplier(s)">Szerkesztés</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="removeSupplier(s)">Törlés</v-btn>
        </div>
      </v-card>
    </ul>
  </template>

  <!-- Rendelések -->
  <template v-else>
    <Modal v-if="showOrder" width="860px" @close="showOrder = false">
    <form novalidate @submit.prevent="saveOrder">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">{{ orderId ? 'Rendelés szerkesztése' : 'Új rendelés' }}</h2>
      <FormMessage :text="oform.message.value || oform.error('order')" />
      <div class="d-grid gc-4 cols-sm-3">
        <v-select label="Beszállító" :error-messages="oform.error('supplier_id')" id="osup" :items="suppliers.filter((x) => x.is_active)" item-title="name" item-value="id" v-model="oform.values.supplier_id" />
        <v-text-field type="date" label="Várható érkezés" :error-messages="oform.error('expected_date')" id="oexp" v-model="oform.values.expected_date" />
        <v-text-field label="Megjegyzés" :error-messages="oform.error('note')" id="onote" v-model="oform.values.note" />
      </div>
      <div class="mb-3 d-flex align-center justify-space-between"><h3 class="ma-0 font-display text-body-large font-weight-bold">Tételek</h3><v-btn variant="outlined" type="button" @click="suggest">Javaslat az alacsony készletből</v-btn></div>
      <div v-for="(l, i) in lines" :key="i" class="mb-3 d-grid align-start ga-2 cols-sm-xff0c37">
        <v-select density="compact" hide-details label="Termék" :items="[{ name: 'Szabad tétel', id: null }, ...products]" item-title="name" item-value="id" v-model="l.product_id" aria-label="Termék" @change="pickProduct(l)" class="mt-0" />
        <div><v-text-field density="compact" hide-details label="Megnevezés" v-model="l.description" placeholder="Megnevezés" aria-label="Megnevezés" class="mt-0" /><p v-if="oform.error(`items.${i}.description`)" class="mt-1 fs-13 font-weight-medium text-error">{{ oform.error(`items.${i}.description`) }}</p></div>
        <div><v-text-field density="compact" hide-details type="number" label="Mennyiség" v-model.number="l.quantity" min="1" aria-label="Mennyiség" class="mt-0" /><p v-if="oform.error(`items.${i}.quantity`)" class="mt-1 fs-13 font-weight-medium text-error">{{ oform.error(`items.${i}.quantity`) }}</p></div>
        <v-text-field density="compact" hide-details type="number" label="Egységár (Ft)" v-model.number="l.unit_cost_huf" min="0" aria-label="Egységár (Ft)" class="mt-0" />
        <v-btn variant="outlined" type="button" :disabled="lines.length === 1" aria-label="Tétel törlése" @click="lines.splice(i, 1)">✕</v-btn>
      </div>
      <v-btn variant="outlined" type="button" @click="lines.push({ product_id: null, description: '', quantity: 1, unit_cost_huf: 0 })" class="mb-4" prepend-icon="$plus">Tétel</v-btn>
      <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">Összesen: <b >{{ formatHuf(total) }}</b></p>
      <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="oform.busy.value">Mentés</v-btn><v-btn variant="outlined" type="button" @click="showOrder = false">Mégse</v-btn></div>
    </form>
    </Modal>

    <v-card v-if="receiving" class="mb-6 mw-640 pa-6">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Bevételezés – {{ receiving.number }}</h2>
      <p class="mt-0 text-body-medium text-medium-emphasis">Add meg a ténylegesen kapott mennyiséget; a készlet ennyivel nő, és az összeg anyagköltség-kiadásként is rögzül.</p>
      <div v-for="i in receiving.items" :key="i.id" class="mb-2 d-flex align-center justify-space-between ga-3 text-body-medium"><span>{{ i.description }} <span class="text-medium-emphasis">(rendelt: {{ i.quantity }})</span></span><v-text-field density="compact" hide-details type="number" v-model.number="received[i.id]" min="0" class="w-24 mt-0" /></div>
      <div class="mt-4 d-flex ga-3"><v-btn color="primary" type="button" @click="confirmReceive">Bevételezés</v-btn><v-btn variant="outlined" type="button" @click="receiving = null">Mégse</v-btn></div>
    </v-card>

    <v-card tag="p" v-if="orders.length === 0" class="text-medium-emphasis pa-6">Még nincs rendelés.</v-card>
    <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
      <v-card tag="li" v-for="o in orders" :key="o.id" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
        <div>
          <b>{{ o.number }}</b> <span class="text-medium-emphasis">· {{ o.supplier?.name }}</span>
          <span class="ms-2 rounded-pill px-2 py-1 text-body-small font-weight-medium" :class="o.status === 'received' ? 'bg-success-soft text-success' : o.status === 'cancelled' ? 'bg-danger-soft text-error' : 'bg-surface-variant text-medium-emphasis'">{{ ORDER_STATUS[o.status] }}</span>
          <div class="text-body-medium text-medium-emphasis">{{ o.items.length }} tétel · {{ formatHuf(o.total_huf) }}{{ o.expected_date ? ' · érkezés: ' + o.expected_date : '' }}</div>
        </div>
        <div v-if="o.status === 'draft' || o.status === 'ordered'" class="d-flex flex-wrap ga-4 text-body-medium font-weight-medium">
          <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="o.status === 'draft'" type="button" @click="markOrdered(o)">Megrendelve</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="startReceive(o)">Bevételezés</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="editOrder(o)">Szerkesztés</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="cancelOrder(o)">Sztornó</v-btn>
        </div>
      </v-card>
    </ul>
  </template>
</template>
