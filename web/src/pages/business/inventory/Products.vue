<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import FormField from '@/components/FormField.vue'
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
    <template #actions><button type="button" class="btn-primary" @click="startNew">Új termék</button></template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showForm" width="720px" @close="showForm = false">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">{{ editingId ? 'Termék szerkesztése' : 'Új termék' }}</h2>
    <FormMessage :text="form.message.value" />
    <div class="grid gap-x-4 sm:grid-cols-2">
      <FormField label="Név" for="pn" :error="form.error('name')"><input id="pn" v-model="form.values.name" class="input" /></FormField>
      <FormField label="Cikkszám" for="sku" :error="form.error('sku')"><input id="sku" v-model="form.values.sku" class="input" /></FormField>
      <FormField label="Eladási ár (Ft)" for="pp" :error="form.error('price_huf')"><input id="pp" v-model.number="form.values.price_huf" class="input" type="number" min="0" /></FormField>
      <FormField label="Beszerzési ár (Ft)" for="cp" :error="form.error('cost_price_huf')"><input id="cp" v-model.number="form.values.cost_price_huf" class="input" type="number" min="0" /></FormField>
      <FormField label="Készlet (db)" for="sq" :error="form.error('stock_quantity')"><input id="sq" v-model.number="form.values.stock_quantity" class="input" type="number" min="0" /></FormField>
      <FormField label="Alacsony készlet küszöb" for="lt" :error="form.error('low_stock_threshold')" hint="ennyi vagy kevesebb → figyelmeztetés"><input id="lt" v-model.number="form.values.low_stock_threshold" class="input" type="number" min="0" /></FormField>
      <FormField label="Kiszerelés mérete" for="ps" :error="form.error('package_size')" hint="pl. 100 (ml) – a receptekhez"><input id="ps" v-model.number="form.values.package_size" class="input" type="number" min="0" step="any" /></FormField>
      <FormField label="Kiszerelés egysége" for="pu" :error="form.error('package_unit')"><input id="pu" v-model="form.values.package_unit" class="input" placeholder="ml, g, db" /></FormField>
      <FormField v-if="suppliers.length" label="Beszállító" for="sup" :error="form.error('supplier_id')">
        <select id="sup" v-model="form.values.supplier_id" class="input"><option :value="null">–</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select>
      </FormField>
    </div>
    <label class="mb-5 flex items-center gap-2 text-sm"><input v-model="form.values.is_active" type="checkbox" class="size-[18px] accent-brand" /> Aktív</label>
    <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button><button type="button" class="btn-ghost" @click="showForm = false">Mégse</button></div>
  </form>
  </Modal>

  <div class="mb-5 flex flex-wrap items-center gap-4">
    <input v-model="search" class="input max-w-[320px]" type="search" placeholder="Keresés név vagy cikkszám szerint" aria-label="Keresés" />
    <label class="flex items-center gap-2 text-sm"><input v-model="lowStock" type="checkbox" class="size-[18px] accent-brand" /> Csak alacsony készlet</label>
  </div>

  <p v-if="products.length === 0" class="card text-muted">Nincs termék.</p>
  <ul v-else class="m-0 grid list-none gap-3 p-0">
    <li v-for="p in products" :key="p.id" class="card !p-4" :class="{ 'opacity-60': !p.is_active }">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <b>{{ p.name }}</b>
          <span v-if="p.is_low_stock" class="ml-2 rounded-full bg-warn-soft px-2 py-0.5 text-xs font-semibold text-warn">alacsony készlet</span>
          <span v-if="!p.is_active" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">inaktív</span>
          <div class="text-sm text-muted">{{ p.sku ? p.sku + ' · ' : '' }}{{ formatHuf(p.price_huf) }} · készlet: <b class="text-ink">{{ p.stock_quantity }} db</b><template v-if="p.open_fraction"> (+{{ p.open_fraction }} megkezdett)</template></div>
        </div>
        <div class="flex gap-4 text-sm font-semibold">
          <button v-if="p.is_active" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="sellingId = sellingId === p.id ? null : p.id">Eladás</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="startEdit(p)">Szerkesztés</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(p)">Törlés</button>
        </div>
      </div>
      <form v-if="sellingId === p.id" class="mt-4 border-t border-line-soft pt-4" novalidate @submit.prevent="sellProduct(p)">
        <FormMessage :text="sell.message.value" />
        <div class="grid gap-x-4 sm:grid-cols-4">
          <FormField label="Mennyiség" for="sqty" :error="sell.error('quantity')"><input id="sqty" v-model.number="sell.values.quantity" class="input" type="number" min="1" /></FormField>
          <FormField label="Fizetés" for="spm" :error="sell.error('payment_method')"><select id="spm" v-model="sell.values.payment_method" class="input"><option v-for="(l, k) in METHOD_LABEL" :key="k" :value="k">{{ l }}</option></select></FormField>
          <FormField label="Vevő neve" for="scn"><input id="scn" v-model="sell.values.customer_name" class="input" /></FormField>
          <FormField label="Vevő e-mail" for="sce" :error="sell.error('customer_email')"><input id="sce" v-model="sell.values.customer_email" class="input" type="email" /></FormField>
        </div>
        <button type="submit" class="btn-primary" :disabled="sell.busy.value">Eladás rögzítése</button>
      </form>
    </li>
  </ul>
  <div v-if="page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
    <span class="text-muted">{{ page.number + 1 }} / {{ page.totalPages }}</span>
    <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= page.totalPages" @click="pageNo++; load()">Következő →</button>
  </div>
</template>
