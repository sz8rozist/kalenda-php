<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { PageInfo } from '@/types/booking'
import { formatHuf, type Service } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface PassType {
  id: number
  kind: 'pass' | 'voucher'
  name: string
  service: { id: number; name: string } | null
  sessions_count: number | null
  value_huf: number | null
  price_huf: number
  validity_days: number
  is_active: boolean
  sold_count: number | null
}
interface SoldPass {
  id: number
  code: string
  name: string | null
  kind: 'pass' | 'voucher' | null
  purchaser_email: string
  recipient_name: string | null
  sessions_remaining: number | null
  balance_huf: number | null
  expires_at: string | null
  source: string
  created_at: string | null
  voucher_url: string
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`

const types = ref<PassType[]>([])
const sold = ref<SoldPass[]>([])
const page = ref<PageInfo>({ size: 20, number: 0, totalElements: 0, totalPages: 0 })
const services = ref<Service[]>([])
const message = ref('')
const error = ref('')
const showCreate = ref(false)
const sellingId = ref<number | null>(null)

const create = useForm({ kind: 'pass' as 'pass' | 'voucher', name: '', service_id: null as number | null, sessions_count: 5 as number | null, value_huf: 10000 as number | null, price_huf: 0 as number | null, validity_days: 365 })
const sell = useForm({ payment_method: 'cash', purchaser_email: '', recipient_name: '', recipient_email: '', sender_name: '', gift_message: '' })

async function load() {
  types.value = (await api<{ pass_types: PassType[] }>(`${base}/pass-types`)).pass_types
  await loadSold(page.value.number)
}
async function loadSold(n: number) {
  const res = await api<{ passes: { content: SoldPass[]; page: PageInfo } }>(`${base}/passes?page=${n}`)
  sold.value = res.passes.content
  page.value = res.passes.page
}
onMounted(async () => {
  services.value = await api<Service[]>(`${base}/services`)
  await load()
})

async function createType() {
  message.value = ''
  const v = create.values
  const pass = v.kind === 'pass'
  const ok = await create.submit(async () => {
    await api(`${base}/pass-types`, {
      method: 'POST',
      json: {
        kind: v.kind, name: v.name, price_huf: v.price_huf, validity_days: v.validity_days,
        service_id: pass ? v.service_id : null, sessions_count: pass ? v.sessions_count : null, value_huf: pass ? null : v.value_huf,
      },
    })
  })
  if (ok) {
    showCreate.value = false
    create.values.name = ''
    message.value = 'A konstrukció létrejött.'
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
const toggle = (t: PassType) => run(() => api(`${base}/pass-types/${t.id}/toggle`, { method: 'PATCH' }), t.is_active ? 'Szüneteltetve.' : 'Aktiválva.')
const remove = (t: PassType) => (window.confirm(`Törlöd: ${t.name}?`) ? run(() => api(`${base}/pass-types/${t.id}`, { method: 'DELETE' }), 'Törölve.') : undefined)

async function sellPass(t: PassType) {
  message.value = ''
  const v = sell.values
  let code = ''
  const ok = await sell.submit(async () => {
    const res = await api<SoldPass>(`${base}/pass-types/${t.id}/sell`, {
      method: 'POST',
      json: {
        payment_method: v.payment_method,
        purchaser_email: v.purchaser_email || null, recipient_name: v.recipient_name || null, recipient_email: v.recipient_email || null,
        sender_name: v.sender_name || null, gift_message: v.gift_message || null,
      },
    })
    code = res.code
  })
  if (ok) {
    sellingId.value = null
    Object.assign(sell.values, { purchaser_email: '', recipient_name: '', recipient_email: '', sender_name: '', gift_message: '' })
    message.value = `Eladva – a beváltó kód: ${code}`
    await load()
  }
}

const detail = (t: PassType) => (t.kind === 'pass' ? `${t.sessions_count} alkalom${t.service ? ' · ' + t.service.name : ' · bármely szolgáltatás'}` : `${formatHuf(t.value_huf)} érték`)
</script>

<template>
  <PageHeader title="Bérletek és utalványok" subtitle="Előre fizetett alkalmak és ajándékutalványok – a kódot foglaláskor lehet beváltani.">
    <template #actions><button type="button" class="btn-primary" @click="showCreate = !showCreate">Új konstrukció</button></template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showCreate" width="640px" @close="showCreate = false">
  <form novalidate @submit.prevent="createType">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Új konstrukció</h2>
    <FormMessage :text="create.message.value" />
    <div class="grid gap-x-4 sm:grid-cols-2">
      <FormField label="Típus" for="kind" :error="create.error('kind')">
        <select id="kind" v-model="create.values.kind" class="input"><option value="pass">Bérlet (alkalmak)</option><option value="voucher">Utalvány (érték)</option></select>
      </FormField>
      <FormField label="Név" for="tname" :error="create.error('name')"><input id="tname" v-model="create.values.name" class="input" placeholder="pl. 5 alkalmas bérlet" /></FormField>
      <template v-if="create.values.kind === 'pass'">
        <FormField label="Alkalmak száma" for="cnt" :error="create.error('sessions_count')"><input id="cnt" v-model.number="create.values.sessions_count" class="input" type="number" min="2" max="100" /></FormField>
        <FormField label="Szolgáltatás" for="svc" :error="create.error('service_id')" hint="üresen bármelyikre jó">
          <select id="svc" v-model="create.values.service_id" class="input"><option :value="null">Bármelyik</option><option v-for="s in services" :key="s.id" :value="s.id">{{ s.name }}</option></select>
        </FormField>
      </template>
      <FormField v-else label="Érték (Ft)" for="val" :error="create.error('value_huf')"><input id="val" v-model.number="create.values.value_huf" class="input" type="number" min="500" step="500" /></FormField>
      <FormField label="Eladási ár (Ft)" for="price" :error="create.error('price_huf')"><input id="price" v-model.number="create.values.price_huf" class="input" type="number" min="100" step="500" /></FormField>
      <FormField label="Érvényesség (nap)" for="valid" :error="create.error('validity_days')"><input id="valid" v-model.number="create.values.validity_days" class="input" type="number" min="30" max="1095" /></FormField>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary" :disabled="create.busy.value">Létrehozás</button>
      <button type="button" class="btn-ghost" @click="showCreate = false">Mégse</button>
    </div>
  </form>
  </Modal>

  <h2 class="mb-3 mt-0 font-display text-xl font-bold">Konstrukciók</h2>
  <p v-if="types.length === 0" class="card text-muted">Még nincs konstrukció.</p>
  <ul v-else class="m-0 mb-8 grid list-none gap-3 p-0">
    <li v-for="t in types" :key="t.id" class="card !p-4" :class="{ 'opacity-60': !t.is_active }">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <b>{{ t.name }}</b>
          <span class="ml-2 rounded-full bg-brand-soft px-2 py-0.5 text-xs font-semibold text-brand">{{ t.kind === 'pass' ? 'bérlet' : 'utalvány' }}</span>
          <span v-if="!t.is_active" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">szünetel</span>
          <div class="text-sm text-muted">{{ detail(t) }} · {{ formatHuf(t.price_huf) }} · {{ t.validity_days }} napig érvényes · {{ t.sold_count ?? 0 }} eladva</div>
        </div>
        <div class="flex flex-wrap gap-4 text-sm font-semibold">
          <button v-if="t.is_active" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="sellingId = sellingId === t.id ? null : t.id">Eladás pultnál</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="toggle(t)">{{ t.is_active ? 'Szüneteltetés' : 'Aktiválás' }}</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(t)">Törlés</button>
        </div>
      </div>

      <form v-if="sellingId === t.id" class="mt-4 border-t border-line-soft pt-4" novalidate @submit.prevent="sellPass(t)">
        <FormMessage :text="sell.message.value" />
        <div class="grid gap-x-4 sm:grid-cols-2">
          <FormField label="Fizetési mód" for="pm" :error="sell.error('payment_method')">
            <select id="pm" v-model="sell.values.payment_method" class="input"><option value="cash">Készpénz</option><option value="card">Kártya</option><option value="transfer">Átutalás</option><option value="other">Egyéb</option></select>
          </FormField>
          <FormField label="Vevő e-mail" for="pe" :error="sell.error('purchaser_email')" hint="opcionális – ide megy a kód"><input id="pe" v-model="sell.values.purchaser_email" class="input" type="email" /></FormField>
          <FormField label="Ajándék – kinek (név)" for="rn" :error="sell.error('recipient_name')"><input id="rn" v-model="sell.values.recipient_name" class="input" /></FormField>
          <FormField label="Ajándék – kinek (e-mail)" for="re" :error="sell.error('recipient_email')"><input id="re" v-model="sell.values.recipient_email" class="input" type="email" /></FormField>
          <FormField label="Ajándékozó neve" for="sn" :error="sell.error('sender_name')"><input id="sn" v-model="sell.values.sender_name" class="input" /></FormField>
          <FormField label="Üzenet" for="gm" :error="sell.error('gift_message')"><input id="gm" v-model="sell.values.gift_message" class="input" /></FormField>
        </div>
        <button type="submit" class="btn-primary" :disabled="sell.busy.value">Eladás rögzítése</button>
      </form>
    </li>
  </ul>

  <h2 class="mb-3 mt-0 font-display text-xl font-bold">Eladott bérletek és utalványok</h2>
  <p v-if="sold.length === 0" class="card text-muted">Még nincs eladott példány.</p>
  <div v-else class="card overflow-x-auto !p-0">
    <table class="w-full border-collapse text-left text-sm">
      <thead>
        <tr class="border-b border-line-soft text-muted">
          <th class="px-4 py-3 font-semibold">Kód</th><th class="px-4 py-3 font-semibold">Megnevezés</th><th class="px-4 py-3 font-semibold">Vevő</th>
          <th class="px-4 py-3 font-semibold">Hátralévő</th><th class="px-4 py-3 font-semibold">Lejár</th><th class="px-4 py-3" />
        </tr>
      </thead>
      <tbody>
        <tr v-for="p in sold" :key="p.id" class="border-b border-line-soft last:border-0">
          <td class="px-4 py-3 font-mono font-semibold">{{ p.code }}</td>
          <td class="px-4 py-3">{{ p.name }}<div v-if="p.recipient_name" class="text-muted">🎁 {{ p.recipient_name }}</div></td>
          <td class="px-4 py-3">{{ p.purchaser_email }}</td>
          <td class="px-4 py-3">{{ p.kind === 'voucher' ? formatHuf(p.balance_huf) : (p.sessions_remaining ?? 0) + ' alkalom' }}</td>
          <td class="px-4 py-3">{{ p.expires_at ?? '–' }}</td>
          <td class="px-4 py-3 text-right"><a :href="p.voucher_url" target="_blank" rel="noopener" class="font-semibold text-brand no-underline">Megnyitás</a></td>
        </tr>
      </tbody>
    </table>
  </div>
  <div v-if="page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost" :disabled="page.number === 0" @click="loadSold(page.number - 1)">← Előző</button>
    <span class="text-muted">{{ page.number + 1 }} / {{ page.totalPages }}</span>
    <button type="button" class="btn-ghost" :disabled="page.number + 1 >= page.totalPages" @click="loadSold(page.number + 1)">Következő →</button>
  </div>
</template>
