<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import Modal from '@/components/Modal.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { METHOD_LABEL, type Product, type Supplier } from '@/types/finance'
import type { PageInfo } from '@/types/booking'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`

const products = ref<Product[]>([])
const page = ref<PageInfo>({ size: 20, number: 0, totalElements: 0, totalPages: 0 })
const suppliers = ref<Supplier[]>([])
const search = ref('')
const lowStock = ref(false)
const pageNo = ref(0)
const message = ref('')
const error = ref('')
const editingId = ref<number | null>(null)
const showForm = ref(false)
const sellingId = ref<number | null>(null)

const form = useForm({ name: '', sku: '', price_huf: 0 as number | null, cost_price_huf: null as number | null, supplier_id: null as number | null, stock_quantity: 0 as number | null, package_size: null as number | null, package_unit: '', low_stock_threshold: null as number | null, is_active: true })
const sell = useForm({ quantity: 1 as number | null, payment_method: 'cash', customer_name: '', customer_email: '' })

async function load() {
  const params = new URLSearchParams({ page: String(pageNo.value) })
  if (search.value) params.set('search', search.value)
  if (lowStock.value) params.set('low_stock', 'true')
  const res = await api<{ products: { content: Product[]; page: PageInfo } }>(`${base}/products?${params}`)
  products.value = res.products.content
  page.value = res.products.page
}
onMounted(async () => {
  try {
    suppliers.value = await api<Supplier[]>(`${base}/suppliers`)
  } catch {
    suppliers.value = [] // a beszerzés nem minden csomagban van
  }
  await load()
})
let timer: ReturnType<typeof setTimeout> | undefined
watch([search, lowStock], () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    pageNo.value = 0
    load()
  }, 300)
})

function startNew() {
  editingId.value = null
  Object.assign(form.values, { name: '', sku: '', price_huf: 0, cost_price_huf: null, supplier_id: null, stock_quantity: 0, package_size: null, package_unit: '', low_stock_threshold: null, is_active: true })
  showForm.value = true
}
function startEdit(p: Product) {
  editingId.value = p.id
  Object.assign(form.values, { name: p.name, sku: p.sku ?? '', price_huf: p.price_huf, cost_price_huf: p.cost_price_huf, supplier_id: p.supplier_id, stock_quantity: p.stock_quantity, package_size: p.package_size, package_unit: p.package_unit ?? '', low_stock_threshold: p.low_stock_threshold, is_active: p.is_active })
  showForm.value = true
}

async function save() {
  message.value = ''
  const v = form.values
  const ok = await form.submit(async () => {
    await api(editingId.value ? `${base}/products/${editingId.value}` : `${base}/products`, {
      method: editingId.value ? 'PATCH' : 'POST',
      json: { ...v, sku: v.sku || null, package_unit: v.package_unit || null },
    })
  })
  if (ok) {
    showForm.value = false
    message.value = 'A termék mentve.'
    await load()
  }
}

async function remove(p: Product) {
  if (!window.confirm(`Törlöd: ${p.name}?`)) return
  error.value = ''
  try {
    const r = await api<{ deleted: boolean }>(`${base}/products/${p.id}`, { method: 'DELETE' })
    message.value = r.deleted ? 'Törölve.' : 'A termékből már adtak el, ezért inaktiválva lett.'
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}

async function sellProduct(p: Product) {
  message.value = ''
  const v = sell.values
  const ok = await sell.submit(async () => {
    await api(`${base}/product-sales`, { method: 'POST', json: { product_id: p.id, quantity: v.quantity, payment_method: v.payment_method, customer_name: v.customer_name || null, customer_email: v.customer_email || null } })
  })
  if (ok) {
    sellingId.value = null
    message.value = 'Az eladás rögzítve.'
    await load()
  }
}
</script>

<template>
  <PageHeader title="Termékek" subtitle="Készlet és termékeladás.">
    <template #actions><v-btn color="primary" type="button" @click="startNew" prepend-icon="$plus">Új termék</v-btn></template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showForm" width="720px" @close="showForm = false">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">{{ editingId ? 'Termék szerkesztése' : 'Új termék' }}</h2>
    <FormMessage :text="form.message.value" />
    <div class="d-grid gc-4 cols-sm-2">
      <v-text-field label="Név" :error-messages="form.error('name')" id="pn" v-model="form.values.name" />
      <v-text-field label="Cikkszám" :error-messages="form.error('sku')" id="sku" v-model="form.values.sku" />
      <v-text-field type="number" label="Eladási ár (Ft)" :error-messages="form.error('price_huf')" id="pp" v-model.number="form.values.price_huf" min="0" />
      <v-text-field type="number" label="Beszerzési ár (Ft)" :error-messages="form.error('cost_price_huf')" id="cp" v-model.number="form.values.cost_price_huf" min="0" />
      <v-text-field type="number" label="Készlet (db)" :error-messages="form.error('stock_quantity')" id="sq" v-model.number="form.values.stock_quantity" min="0" />
      <v-text-field type="number" label="Alacsony készlet küszöb" :error-messages="form.error('low_stock_threshold')" hint="ennyi vagy kevesebb → figyelmeztetés" persistent-hint id="lt" v-model.number="form.values.low_stock_threshold" min="0" />
      <v-text-field type="number" label="Kiszerelés mérete" :error-messages="form.error('package_size')" hint="pl. 100 (ml) – a receptekhez" persistent-hint id="ps" v-model.number="form.values.package_size" min="0" step="any" />
      <v-text-field label="Kiszerelés egysége" :error-messages="form.error('package_unit')" id="pu" v-model="form.values.package_unit" placeholder="ml, g, db" />
      <v-select label="Beszállító" :error-messages="form.error('supplier_id')" id="sup" :items="[{ name: '–', id: null }, ...suppliers]" item-title="name" item-value="id" v-model="form.values.supplier_id" v-if="suppliers.length" />
    </div>
    <v-checkbox v-model="form.values.is_active" label="Aktív" class="mb-5" />
    <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn><v-btn variant="outlined" type="button" @click="showForm = false">Mégse</v-btn></div>
  </form>
  </Modal>

  <div class="mb-5 d-flex flex-wrap align-center ga-4">
    <v-text-field density="compact" hide-details type="search" label="Keresés" v-model="search" placeholder="Keresés név vagy cikkszám szerint" aria-label="Keresés" class="mw-320 mt-0" />
    <v-checkbox v-model="lowStock" label="Csak alacsony készlet" />
  </div>

  <v-card tag="p" v-if="products.length === 0" class="text-medium-emphasis pa-6">Nincs termék.</v-card>
  <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
    <v-card tag="li" v-for="p in products" :key="p.id" :class="{ 'op-60': !p.is_active }" class="pa-4">
      <div class="d-flex flex-wrap align-center justify-space-between ga-3">
        <div>
          <b>{{ p.name }}</b>
          <span v-if="p.is_low_stock" class="ms-2 rounded-pill bg-warn-soft px-2 py-1 text-body-small font-weight-medium text-warning">alacsony készlet</span>
          <span v-if="!p.is_active" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">inaktív</span>
          <div class="text-body-medium text-medium-emphasis">{{ p.sku ? p.sku + ' · ' : '' }}{{ formatHuf(p.price_huf) }} · készlet: <b >{{ p.stock_quantity }} db</b><template v-if="p.open_fraction"> (+{{ p.open_fraction }} megkezdett)</template></div>
        </div>
        <div class="d-flex ga-4 text-body-medium font-weight-medium">
          <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="p.is_active" type="button" @click="sellingId = sellingId === p.id ? null : p.id">Eladás</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="startEdit(p)">Szerkesztés</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(p)">Törlés</v-btn>
        </div>
      </div>
      <form v-if="sellingId === p.id" class="mt-4 border-t bc-soft pt-4" novalidate @submit.prevent="sellProduct(p)">
        <FormMessage :text="sell.message.value" />
        <div class="d-grid gc-4 cols-sm-4">
          <v-text-field type="number" label="Mennyiség" :error-messages="sell.error('quantity')" id="sqty" v-model.number="sell.values.quantity" min="1" />
          <v-select label="Fizetés" :error-messages="sell.error('payment_method')" id="spm" :items="Object.entries(METHOD_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))" v-model="sell.values.payment_method" />
          <v-text-field label="Vevő neve" id="scn" v-model="sell.values.customer_name" />
          <v-text-field type="email" label="Vevő e-mail" :error-messages="sell.error('customer_email')" id="sce" v-model="sell.values.customer_email" />
        </div>
        <v-btn color="primary" type="submit" :disabled="sell.busy.value">Eladás rögzítése</v-btn>
      </form>
    </v-card>
  </ul>
  <Pagination v-if="page.totalPages > 1" :page="pageNo" :total-pages="page.totalPages" :total-elements="page.totalElements" label="termék" @change="pageNo = $event; load()" />
</template>
