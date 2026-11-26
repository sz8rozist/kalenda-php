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
  <section class="card mt-6 max-w-[640px]">
    <h2 class="mb-1 mt-0 font-display text-xl font-bold">Anyagszükséglet (recept)</h2>
    <p class="mb-4 mt-0 text-sm text-muted">Mit használ fel egy alkalom? Teljesítéskor a készlet automatikusan csökken.</p>
    <FormMessage :text="message" tone="ok" />
    <FormMessage :text="error" />
    <div v-for="(r, i) in rows" :key="i" class="mb-3 grid items-start gap-2 sm:grid-cols-[1fr_130px_auto]">
      <div>
        <select v-model="r.product_id" class="input" aria-label="Termék"><option :value="null" disabled>Válassz…</option><option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option></select>
        <p v-if="errors[`materials.${i}.product_id`]" class="mt-1 text-[13px] font-semibold text-danger">{{ errors[`materials.${i}.product_id`]![0] }}</p>
      </div>
      <div>
        <div class="flex items-center gap-1"><input v-model.number="r.quantity" class="input" type="number" min="0" step="any" aria-label="Mennyiség" /><span class="text-sm text-muted">{{ unit(r.product_id) }}</span></div>
        <p v-if="errors[`materials.${i}.quantity`]" class="mt-1 text-[13px] font-semibold text-danger">{{ errors[`materials.${i}.quantity`]![0] }}</p>
      </div>
      <button type="button" class="btn-ghost" aria-label="Sor törlése" @click="rows.splice(i, 1)">✕</button>
    </div>
    <div class="flex flex-wrap items-center gap-3">
      <button type="button" class="btn-ghost" @click="rows.push({ product_id: null, quantity: 1 })">+ Anyag</button>
      <button type="button" class="btn-primary" @click="save">Recept mentése</button>
      <span v-if="margin" class="text-sm text-muted">Anyagköltség: <b class="text-ink">{{ formatHuf(margin.material_cost_huf) }}</b> · fedezet: <b class="text-ink">{{ formatHuf(margin.margin_huf) }}</b><template v-if="margin.margin_percent !== null"> ({{ margin.margin_percent }}%)</template></span>
    </div>
  </section>
</template>
