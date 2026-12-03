<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import Modal from '@/components/Modal.vue'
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
    <template #actions><v-btn color="primary" type="button" @click="showCreate = !showCreate" prepend-icon="$plus">Új konstrukció</v-btn></template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <Modal v-if="showCreate" width="640px" @close="showCreate = false">
  <form novalidate @submit.prevent="createType">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Új konstrukció</h2>
    <FormMessage :text="create.message.value" />
    <div class="d-grid gc-4 cols-sm-2">
      <v-select label="Típus" :error-messages="create.error('kind')" id="kind" :items="[{ title: 'Bérlet (alkalmak)', value: 'pass' }, { title: 'Utalvány (érték)', value: 'voucher' }]" v-model="create.values.kind" />
      <v-text-field label="Név" :error-messages="create.error('name')" id="tname" v-model="create.values.name" placeholder="pl. 5 alkalmas bérlet" />
      <template v-if="create.values.kind === 'pass'">
        <v-text-field type="number" label="Alkalmak száma" :error-messages="create.error('sessions_count')" id="cnt" v-model.number="create.values.sessions_count" min="2" max="100" />
        <v-select label="Szolgáltatás" :error-messages="create.error('service_id')" hint="üresen bármelyikre jó" persistent-hint id="svc" :items="[{ name: 'Bármelyik', id: null }, ...services]" item-title="name" item-value="id" v-model="create.values.service_id" />
      </template>
      <v-text-field type="number" label="Érték (Ft)" :error-messages="create.error('value_huf')" id="val" v-model.number="create.values.value_huf" min="500" step="500" v-else />
      <v-text-field type="number" label="Eladási ár (Ft)" :error-messages="create.error('price_huf')" id="price" v-model.number="create.values.price_huf" min="100" step="500" />
      <v-text-field type="number" label="Érvényesség (nap)" :error-messages="create.error('validity_days')" id="valid" v-model.number="create.values.validity_days" min="30" max="1095" />
    </div>
    <div class="d-flex ga-3">
      <v-btn color="primary" type="submit" :disabled="create.busy.value">Létrehozás</v-btn>
      <v-btn variant="outlined" type="button" @click="showCreate = false">Mégse</v-btn>
    </div>
  </form>
  </Modal>

  <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Konstrukciók</h2>
  <v-card tag="p" v-if="types.length === 0" class="text-medium-emphasis pa-6">Még nincs konstrukció.</v-card>
  <ul v-else class="ma-0 mb-8 d-grid list-none ga-3 pa-0">
    <v-card tag="li" v-for="t in types" :key="t.id" :class="{ 'op-60': !t.is_active }" class="pa-4">
      <div class="d-flex flex-wrap align-center justify-space-between ga-3">
        <div>
          <b>{{ t.name }}</b>
          <span class="ms-2 rounded-pill bg-brand-soft px-2 py-1 text-body-small font-weight-medium text-primary">{{ t.kind === 'pass' ? 'bérlet' : 'utalvány' }}</span>
          <span v-if="!t.is_active" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">szünetel</span>
          <div class="text-body-medium text-medium-emphasis">{{ detail(t) }} · {{ formatHuf(t.price_huf) }} · {{ t.validity_days }} napig érvényes · {{ t.sold_count ?? 0 }} eladva</div>
        </div>
        <div class="d-flex flex-wrap ga-4 text-body-medium font-weight-medium">
          <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="t.is_active" type="button" @click="sellingId = sellingId === t.id ? null : t.id">Eladás pultnál</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="toggle(t)">{{ t.is_active ? 'Szüneteltetés' : 'Aktiválás' }}</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(t)">Törlés</v-btn>
        </div>
      </div>

      <form v-if="sellingId === t.id" class="mt-4 border-t bc-soft pt-4" novalidate @submit.prevent="sellPass(t)">
        <FormMessage :text="sell.message.value" />
        <div class="d-grid gc-4 cols-sm-2">
          <v-select label="Fizetési mód" :error-messages="sell.error('payment_method')" id="pm" :items="[{ title: 'Készpénz', value: 'cash' }, { title: 'Kártya', value: 'card' }, { title: 'Átutalás', value: 'transfer' }, { title: 'Egyéb', value: 'other' }]" v-model="sell.values.payment_method" />
          <v-text-field type="email" label="Vevő e-mail" :error-messages="sell.error('purchaser_email')" hint="opcionális – ide megy a kód" persistent-hint id="pe" v-model="sell.values.purchaser_email" />
          <v-text-field label="Ajándék – kinek (név)" :error-messages="sell.error('recipient_name')" id="rn" v-model="sell.values.recipient_name" />
          <v-text-field type="email" label="Ajándék – kinek (e-mail)" :error-messages="sell.error('recipient_email')" id="re" v-model="sell.values.recipient_email" />
          <v-text-field label="Ajándékozó neve" :error-messages="sell.error('sender_name')" id="sn" v-model="sell.values.sender_name" />
          <v-text-field label="Üzenet" :error-messages="sell.error('gift_message')" id="gm" v-model="sell.values.gift_message" />
        </div>
        <v-btn color="primary" type="submit" :disabled="sell.busy.value">Eladás rögzítése</v-btn>
      </form>
    </v-card>
  </ul>

  <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Eladott bérletek és utalványok</h2>
  <v-card tag="p" v-if="sold.length === 0" class="text-medium-emphasis pa-6">Még nincs eladott példány.</v-card>
  <v-card v-else class="overflow-x-auto pa-0">
    <v-table density="comfortable">
      <thead>
        <tr class="border-b bc-soft text-medium-emphasis">
          <th class="px-4 py-3 font-weight-medium">Kód</th><th class="px-4 py-3 font-weight-medium">Megnevezés</th><th class="px-4 py-3 font-weight-medium">Vevő</th>
          <th class="px-4 py-3 font-weight-medium">Hátralévő</th><th class="px-4 py-3 font-weight-medium">Lejár</th><th class="px-4 py-3" />
        </tr>
      </thead>
      <tbody>
        <tr v-for="p in sold" :key="p.id" class="border-b bc-soft last-nb">
          <td class="px-4 py-3 font-mono font-weight-medium">{{ p.code }}</td>
          <td class="px-4 py-3">{{ p.name }}<div v-if="p.recipient_name" class="text-medium-emphasis">🎁 {{ p.recipient_name }}</div></td>
          <td class="px-4 py-3">{{ p.purchaser_email }}</td>
          <td class="px-4 py-3">{{ p.kind === 'voucher' ? formatHuf(p.balance_huf) : (p.sessions_remaining ?? 0) + ' alkalom' }}</td>
          <td class="px-4 py-3">{{ p.expires_at ?? '–' }}</td>
          <td class="px-4 py-3 text-right"><a :href="p.voucher_url" target="_blank" rel="noopener" class="font-weight-medium text-primary text-decoration-none">Megnyitás</a></td>
        </tr>
      </tbody>
    </v-table>
  </v-card>
  <Pagination v-if="page.totalPages > 1" :page="page.number" :total-pages="page.totalPages" :total-elements="page.totalElements" label="bérlet" @change="loadSold" />
</template>
