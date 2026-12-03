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
  draft: { label: 'piszkozat', cls: 'bg-surface-variant text-medium-emphasis' },
  sent: { label: 'elküldve', cls: 'bg-brand-soft text-primary' },
  accepted: { label: 'elfogadva', cls: 'bg-success-soft text-success' },
  converted: { label: 'számlává alakítva', cls: 'bg-surface-variant text-medium-emphasis' },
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
      <v-btn color="primary" type="button" @click="startNew" prepend-icon="$plus">Új ajánlat</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showForm" width="860px" @close="showForm = false">
  <form novalidate @submit.prevent="save">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">{{ editingId ? 'Ajánlat szerkesztése' : 'Új ajánlat' }}</h2>
    <FormMessage :text="form.message.value" />
    <div class="d-grid gc-4 cols-sm-3">
      <v-text-field label="Vevő neve" :error-messages="form.error('customer_name')" id="qn" v-model="form.values.customer_name" />
      <v-text-field type="email" label="Vevő e-mail" :error-messages="form.error('customer_email')" id="qe" v-model="form.values.customer_email" />
      <v-text-field type="date" label="Érvényes eddig" :error-messages="form.error('valid_until')" id="qv" v-model="form.values.valid_until" />
    </div>
    <h3 class="mb-2 mt-2 font-display text-body-large font-weight-bold">Tételek</h3>
    <p v-if="form.error('items')" class="mb-2 fs-13 font-weight-medium text-error">{{ form.error('items') }}</p>
    <div v-for="(it, i) in items" :key="i" class="mb-3 d-grid align-start ga-2 cols-sm-xf30b58">
      <div><v-text-field density="compact" hide-details label="Megnevezés" v-model="it.name" placeholder="Megnevezés" aria-label="Megnevezés" class="mt-0" /><p v-if="form.error(`items.${i}.name`)" class="mt-1 fs-13 font-weight-medium text-error">{{ form.error(`items.${i}.name`) }}</p></div>
      <div><v-text-field density="compact" hide-details type="number" label="Mennyiség" v-model.number="it.qty" min="0" step="any" aria-label="Mennyiség" class="mt-0" /><p v-if="form.error(`items.${i}.qty`)" class="mt-1 fs-13 font-weight-medium text-error">{{ form.error(`items.${i}.qty`) }}</p></div>
      <div><v-text-field density="compact" hide-details type="number" label="Bruttó egységár (Ft)" v-model.number="it.unit_price_huf" min="0" aria-label="Bruttó egységár (Ft)" class="mt-0" /><p v-if="form.error(`items.${i}.unit_price_huf`)" class="mt-1 fs-13 font-weight-medium text-error">{{ form.error(`items.${i}.unit_price_huf`) }}</p></div>
      <v-btn variant="outlined" type="button" :disabled="items.length === 1" aria-label="Tétel törlése" @click="items.splice(i, 1)">✕</v-btn>
    </div>
    <v-btn variant="outlined" type="button" @click="items.push({ name: '', qty: 1, unit_price_huf: 0 })" class="mb-4" prepend-icon="$plus">Tétel</v-btn>
    <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">Összesen (bruttó): <b >{{ formatHuf(total()) }}</b></p>
    <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn><v-btn variant="outlined" type="button" @click="showForm = false">Mégse</v-btn></div>
  </form>
  </Modal>

  <div class="mb-5 d-flex flex-wrap align-end ga-3">
    <v-select label="Állapot" :items="[{ title: 'Mind', value: '' }, ...Object.entries(STATUS).map(([k, s]) => ({ title: `${s.label}`, value: k }))]" v-model="status" class="mt-1 w-48 text-body-medium font-weight-medium" />
  </div>

  <LoadingSpinner v-if="!data" />
  <v-card tag="p" v-else-if="data.content.length === 0" class="text-medium-emphasis pa-6">Nincs ajánlat.</v-card>
  <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
    <v-card tag="li" v-for="q in data.content" :key="q.id" class="pa-4">
      <div class="d-flex flex-wrap align-center justify-space-between ga-3">
        <div>
          <b>{{ q.customer?.name }}</b>
          <span class="ms-2 rounded-pill px-2 py-1 text-body-small font-weight-medium" :class="STATUS[q.status].cls">{{ STATUS[q.status].label }}</span>
          <div class="text-body-medium text-medium-emphasis">
            {{ q.items.map((i) => i.name).join(', ') }} · {{ q.created_at ? dateOf(q.created_at) : '' }}{{ q.valid_until ? ' · érvényes: ' + q.valid_until : '' }}
          </div>
        </div>
        <div class="d-flex flex-wrap align-center ga-4 text-body-medium font-weight-medium">
          <b class="text-body-large">{{ formatHuf(q.total_huf) }}</b>
          <template v-if="q.status !== 'converted'">
            <v-select density="compact" hide-details label="Állapot" :items="[{ title: 'piszkozat', value: 'draft' }, { title: 'elküldve', value: 'sent' }, { title: 'elfogadva', value: 'accepted' }]" :value="q.status" aria-label="Állapot" @change="setStatus(q, ($event.target as HTMLSelectElement).value as Quote['status'])" class="h-9 w-40 py-0 text-body-medium mt-0" />
            <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="startEdit(q)">Szerkesztés</v-btn>
            <v-btn color="primary" size="small" type="button" @click="convert(q)" class="text-body-medium">Számlává alakítás</v-btn>
            <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(q)">Törlés</v-btn>
          </template>
          <RouterLink v-else :to="`/business/${businessId}/invoices`" class="text-primary text-decoration-none">Számla megnyitása →</RouterLink>
        </div>
      </div>
    </v-card>
  </ul>
  <Pagination v-if="data && data.page.totalPages > 1" :page="pageNo" :total-pages="data.page.totalPages" :total-elements="data.page.totalElements" label="ajánlat" @change="pageNo = $event; load()" />
</template>
