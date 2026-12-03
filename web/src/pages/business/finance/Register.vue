<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { addDays, parseISO, timeOf, toISO } from '@/lib/dates'
import { KIND_LABEL, METHOD_LABEL, type RegisterDay } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}/register`

const date = ref(toISO(new Date()))
const day = ref<RegisterDay | null>(null)
const message = ref('')
const error = ref('')
const countedCash = ref<number | null>(null)
const closeNote = ref('')

const entry = useForm({ kind: 'income', method: 'cash', amount_huf: null as number | null, description: '', issue_document: false, customer_name: '', customer_email: '', vat: '' })

async function load() {
  day.value = await api<RegisterDay>(`${base}?date=${date.value}`)
  countedCash.value = day.value.summary.closure ? day.value.summary.closure.counted_cash_huf : day.value.summary.expected_cash
}
onMounted(load)
watch(date, load)

const closed = computed(() => !!day.value?.summary.closure)
const label = computed(() => parseISO(date.value).toLocaleDateString('hu-HU', { year: 'numeric', month: 'long', day: 'numeric', weekday: 'long' }))
const shift = (n: number) => (date.value = toISO(addDays(parseISO(date.value), n)))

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

async function addEntry() {
  message.value = ''
  const v = entry.values
  const ok = await entry.submit(async () => {
    await api(`${base}/payments`, { method: 'POST', json: { kind: v.kind, method: v.method, amount_huf: v.amount_huf, description: v.description || null, date: date.value, issue_document: v.issue_document, customer_name: v.customer_name || null, customer_email: v.customer_email || null, vat: v.vat || null } })
  })
  if (ok) {
    entry.values.amount_huf = null
    entry.values.description = ''
    entry.values.issue_document = false
    entry.values.customer_name = ''
    entry.values.customer_email = ''
    await load()
  }
}

const pay = (id: number, method: string) => run(() => api(`${base}/appointments/${id}/pay`, { method: 'POST', json: { method } }), 'A fizetés rögzítve.')
const remove = (id: number) => (window.confirm('Törlöd ezt a tételt?') ? run(() => api(`${base}/payments/${id}`, { method: 'DELETE' }), 'A tétel törölve.') : undefined)
const close = () => run(() => api(`${base}/close`, { method: 'POST', json: { date: date.value, counted_cash_huf: countedCash.value ?? 0, note: closeNote.value || null } }), 'A nap lezárva.')
const reopen = () => (window.confirm('Feloldod a zárást?') ? run(() => api(`${base}/reopen`, { method: 'POST', json: { date: date.value } }), 'A zárás feloldva.') : undefined)
</script>

<template>
  <PageHeader title="Pénztár" subtitle="Napi forgalom, helyszíni fizetések és napi zárás.">
    <template #actions>
      <v-btn variant="outlined" type="button" @click="shift(-1)">←</v-btn>
      <v-text-field density="compact" hide-details type="date" label="Nap" v-model="date" aria-label="Nap" class="w-44 mt-0" />
      <v-btn variant="outlined" type="button" @click="shift(1)">→</v-btn>
    </template>
  </PageHeader>
  <p class="mt-n3 mb-4 text-body-medium text-capitalize text-medium-emphasis">{{ label }}</p>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!day" />
  <template v-else>
    <p v-if="closed" class="mb-5 rounded-lg bg-surface-variant px-4 py-3 text-body-medium font-weight-medium text-medium-emphasis">
      Ez a nap le van zárva – a tételek nem módosíthatók.
      <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="reopen" class="ms-2">Zárás feloldása</v-btn>
    </p>

    <div class="mb-6 d-grid ga-3 cols-sm-2 cols-lg-4">
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Bevétel összesen</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(day.summary.income_total) }}</div></v-card>
      <v-card v-for="(amount, m) in day.summary.by_method" :key="m" class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">{{ METHOD_LABEL[m] }}</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(amount) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Online előleg (tájékoztató)</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(day.summary.online_total) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Várt készpénz</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(day.summary.expected_cash) }}</div><div class="text-body-small text-medium-emphasis">nyitó {{ formatHuf(day.summary.opening_cash) }} · be {{ formatHuf(day.summary.cash_in) }} · ki {{ formatHuf(day.summary.cash_out) }}</div></v-card>
    </div>

    <div class="d-grid align-start ga-5 cols-lg-2">
      <div class="d-grid ga-5">
        <v-card tag="section" v-if="day.summary.unpaid_appointments.length" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Lefizetésre váró foglalások</h2>
          <ul class="ma-0 list-none pa-0 text-body-medium">
            <li v-for="u in day.summary.unpaid_appointments" :key="u.id" class="d-flex flex-wrap align-center justify-space-between ga-2 border-b bc-soft py-3 last-nb">
              <span><b>{{ u.time }}</b> {{ u.customer }} · {{ u.service }}<span class="text-medium-emphasis"> · {{ formatHuf(u.due_huf) }}</span></span>
              <span class="d-flex ga-2">
                <v-btn variant="outlined" type="button" @click="pay(u.id, 'cash')" class="py-2">Készpénz</v-btn>
                <v-btn variant="outlined" type="button" @click="pay(u.id, 'card')" class="py-2">Kártya</v-btn>
              </span>
            </li>
          </ul>
        </v-card>

        <v-card tag="section" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Tételek</h2>
          <p v-if="day.summary.payments.length === 0" class="text-body-medium text-medium-emphasis">Nincs tétel ezen a napon.</p>
          <ul v-else class="ma-0 list-none pa-0 text-body-medium">
            <li v-for="p in day.summary.payments" :key="p.id" class="d-flex align-center justify-space-between ga-3 border-b bc-soft py-3 last-nb">
              <span>
                <b>{{ timeOf(p.paid_at) }}</b> {{ KIND_LABEL[p.kind] }} · {{ METHOD_LABEL[p.method] }}
                <span v-if="p.description || p.appointment?.customer" class="text-medium-emphasis"> · {{ p.appointment?.customer?.name ?? p.description }}</span>
              </span>
              <span class="d-flex align-center ga-3">
                <b :class="p.kind === 'cash_out' ? 'text-error' : 'text-success'">{{ p.kind === 'cash_out' ? '−' : '+' }}{{ formatHuf(p.amount_huf) }}</b>
                <v-btn variant="text" size="small" density="comfortable" color="error" v-if="!closed" type="button" aria-label="Törlés" @click="remove(p.id)">✕</v-btn>
              </span>
            </li>
          </ul>
        </v-card>
      </div>

      <div class="d-grid ga-5">
        <v-card tag="form" v-if="!closed" novalidate @submit.prevent="addEntry" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Új tétel</h2>
          <FormMessage :text="entry.message.value || entry.error('register')" />
          <div class="d-grid gc-4 cols-sm-2">
            <v-select label="Típus" :error-messages="entry.error('kind')" id="kind" :items="Object.entries(KIND_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))" v-model="entry.values.kind" />
            <v-select label="Fizetési mód" :error-messages="entry.error('method')" id="method" :items="Object.entries(METHOD_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))" v-model="entry.values.method" v-if="entry.values.kind === 'income'" />
            <v-text-field type="number" label="Összeg (Ft)" :error-messages="entry.error('amount_huf')" id="amount" v-model.number="entry.values.amount_huf" min="1" />
            <v-text-field label="Megjegyzés" :error-messages="entry.error('description')" id="desc" v-model="entry.values.description" />
          </div>
          <template v-if="day.invoicing_ready && entry.values.kind === 'income'">
            <v-checkbox v-model="entry.values.issue_document" label="Bizonylat (számla / nyugta) kiállítása" class="mb-3" />
            <div v-if="entry.values.issue_document" class="d-grid gc-4 cols-sm-3">
              <v-text-field label="Vevő neve" :error-messages="entry.error('customer_name')" id="icn" v-model="entry.values.customer_name" />
              <v-text-field type="email" label="Vevő e-mail" :error-messages="entry.error('customer_email')" id="ice" v-model="entry.values.customer_email" />
              <v-select label="ÁFA" :error-messages="entry.error('vat')" id="ivat" :items="[{ title: `Alapért. (${day.default_vat})`, value: '' }, ...day.vat_codes.map((c) => ({ title: `${c}`, value: c }))]" v-model="entry.values.vat" />
            </div>
          </template>
          <v-btn color="primary" type="submit" :disabled="entry.busy.value">Rögzítés</v-btn>
        </v-card>

        <v-card tag="section" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Napi zárás</h2>
          <template v-if="day.summary.closure">
            <p class="text-body-medium">Leszámolt készpénz: <b>{{ formatHuf(day.summary.closure.counted_cash_huf) }}</b> · eltérés: <b :class="day.summary.closure.difference_huf !== 0 ? 'text-error' : 'text-success'">{{ formatHuf(day.summary.closure.difference_huf) }}</b></p>
            <p v-if="day.summary.closure.note" class="text-body-medium text-medium-emphasis">{{ day.summary.closure.note }}</p>
          </template>
          <form v-else novalidate @submit.prevent="close">
            <v-text-field type="number" label="Leszámolt készpénz (Ft)" hint="Várt: a fenti összesítő szerint." persistent-hint id="counted" v-model.number="countedCash" min="0" />
            <v-text-field label="Megjegyzés" id="cnote" v-model="closeNote" />
            <v-btn color="primary" type="submit">Nap lezárása</v-btn>
          </form>
        </v-card>

        <v-card tag="section" v-if="day.recent_closures.length" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Korábbi zárások</h2>
          <ul class="ma-0 list-none pa-0 text-body-medium">
            <li v-for="c in day.recent_closures" :key="c.id" class="d-flex justify-space-between border-b bc-soft py-2 last-nb">
              <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="date = c.date">{{ c.date }}</v-btn>
              <span>{{ formatHuf(c.counted_cash_huf) }} <span :class="c.difference_huf !== 0 ? 'text-error' : 'text-medium-emphasis'">({{ c.difference_huf > 0 ? '+' : '' }}{{ c.difference_huf }})</span></span>
            </li>
          </ul>
        </v-card>
      </div>
    </div>
  </template>
</template>
