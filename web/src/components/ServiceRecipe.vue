<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { api } from '@/lib/api'
import type { Product } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { onMounted, ref } from 'vue'

/** A szolgáltatás anyagszükséglete (recept): foglalás teljesítésekor ennyivel csökken a készlet; a fedezet az árból számolódik. */
const props = defineProps<{ businessId: number | string; serviceId: number | string }>()

interface ServiceWithRecipe {
  materials?: { product_id: number; quantity: number }[]
  margin?: { material_cost_huf: number; margin_huf: number; margin_percent: number | null }
}
const products = ref<Product[]>([])
const rows = ref<{ product_id: number | null; quantity: number | null }[]>([])
const margin = ref<ServiceWithRecipe['margin'] | null>(null)
const message = ref('')
const error = ref('')
const errors = ref<Record<string, string[]>>({})

const path = `/businesses/${props.businessId}/services/${props.serviceId}`

onMounted(async () => {
  products.value = (await api<{ products: { content: Product[] } }>(`/businesses/${props.businessId}/products?size=100`)).products.content
  const s = await api<ServiceWithRecipe>(path)
  rows.value = (s.materials ?? []).map((m) => ({ product_id: m.product_id, quantity: m.quantity }))
  margin.value = s.margin ?? null
})

const unit = (id: number | null) => {
  const p = products.value.find((x) => x.id === id)
  return p ? (p.package_size ? `${p.package_unit}` : 'db') : ''
}

async function save() {
  message.value = ''
  error.value = ''
  errors.value = {}
  try {
    const s = await api<ServiceWithRecipe>(`${path}/materials`, { method: 'PUT', json: { materials: rows.value.filter((r) => r.product_id) } })
    margin.value = s.margin ?? null
    message.value = 'A recept mentve.'
  } catch (e) {
    const err = e as { errors?: Record<string, string[]>; message?: string }
    errors.value = err.errors ?? {}
    error.value = Object.keys(errors.value).length ? '' : (err.message ?? 'Hiba történt.')
  }
}
</script>

<template>
  <v-card tag="section" class="mt-6 mw-640 pa-6">
    <h2 class="mb-1 mt-0 font-display text-title-large font-weight-bold">Anyagszükséglet (recept)</h2>
    <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">Mit használ fel egy alkalom? Teljesítéskor a készlet automatikusan csökken.</p>
    <FormMessage :text="message" tone="ok" />
    <FormMessage :text="error" />
    <div v-for="(r, i) in rows" :key="i" class="mb-3 d-grid align-start ga-2 cols-sm-x2dbd1a">
      <div>
        <v-select density="compact" hide-details label="Termék" :items="[{ name: 'Válassz…', id: null }, ...products]" item-title="name" item-value="id" v-model="r.product_id" aria-label="Termék" class="mt-0" />
        <p v-if="errors[`materials.${i}.product_id`]" class="mt-1 fs-13 font-weight-medium text-error">{{ errors[`materials.${i}.product_id`]![0] }}</p>
      </div>
      <div>
        <div class="d-flex align-center ga-1"><v-text-field density="compact" hide-details type="number" label="Mennyiség" v-model.number="r.quantity" min="0" step="any" aria-label="Mennyiség" class="mt-0" /><span class="text-body-medium text-medium-emphasis">{{ unit(r.product_id) }}</span></div>
        <p v-if="errors[`materials.${i}.quantity`]" class="mt-1 fs-13 font-weight-medium text-error">{{ errors[`materials.${i}.quantity`]![0] }}</p>
      </div>
      <v-btn variant="outlined" type="button" aria-label="Sor törlése" @click="rows.splice(i, 1)">✕</v-btn>
    </div>
    <div class="d-flex flex-wrap align-center ga-3">
      <v-btn variant="outlined" type="button" @click="rows.push({ product_id: null, quantity: 1 })">+ Anyag</v-btn>
      <v-btn color="primary" type="button" @click="save">Recept mentése</v-btn>
      <span v-if="margin" class="text-body-medium text-medium-emphasis">Anyagköltség: <b >{{ formatHuf(margin.material_cost_huf) }}</b> · fedezet: <b >{{ formatHuf(margin.margin_huf) }}</b><template v-if="margin.margin_percent !== null"> ({{ margin.margin_percent }}%)</template></span>
    </div>
  </v-card>
</template>
