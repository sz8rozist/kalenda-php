<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
      <button type="button" class="btn-ghost" @click="shift(-1)">←</button>
      <input v-model="date" type="date" class="input !w-44" aria-label="Nap" />
      <button type="button" class="btn-ghost" @click="shift(1)">→</button>
    </template>
  </PageHeader>
  <p class="-mt-3 mb-4 text-sm capitalize text-muted">{{ label }}</p>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!day" />
  <template v-else>
    <p v-if="closed" class="mb-5 rounded-xl bg-surface-2 px-4 py-3 text-sm font-semibold text-muted">
      Ez a nap le van zárva – a tételek nem módosíthatók.
      <button type="button" class="ml-2 cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="reopen">Zárás feloldása</button>
    </p>

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Bevétel összesen</div><div class="font-display text-xl font-extrabold">{{ formatHuf(day.summary.income_total) }}</div></div>
      <div v-for="(amount, m) in day.summary.by_method" :key="m" class="card !p-4"><div class="text-xs font-semibold text-muted">{{ METHOD_LABEL[m] }}</div><div class="font-display text-xl font-extrabold">{{ formatHuf(amount) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Online előleg (tájékoztató)</div><div class="font-display text-xl font-extrabold">{{ formatHuf(day.summary.online_total) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Várt készpénz</div><div class="font-display text-xl font-extrabold">{{ formatHuf(day.summary.expected_cash) }}</div><div class="text-xs text-muted">nyitó {{ formatHuf(day.summary.opening_cash) }} · be {{ formatHuf(day.summary.cash_in) }} · ki {{ formatHuf(day.summary.cash_out) }}</div></div>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-2">
      <div class="grid gap-5">
        <section v-if="day.summary.unpaid_appointments.length" class="card">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Lefizetésre váró foglalások</h2>
          <ul class="m-0 list-none p-0 text-sm">
            <li v-for="u in day.summary.unpaid_appointments" :key="u.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-line-soft py-2.5 last:border-0">
              <span><b>{{ u.time }}</b> {{ u.customer }} · {{ u.service }}<span class="text-muted"> · {{ formatHuf(u.due_huf) }}</span></span>
              <span class="flex gap-2">
                <button type="button" class="btn-ghost !px-3 !py-1.5" @click="pay(u.id, 'cash')">Készpénz</button>
                <button type="button" class="btn-ghost !px-3 !py-1.5" @click="pay(u.id, 'card')">Kártya</button>
              </span>
            </li>
          </ul>
        </section>

        <section class="card">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Tételek</h2>
          <p v-if="day.summary.payments.length === 0" class="text-sm text-muted">Nincs tétel ezen a napon.</p>
          <ul v-else class="m-0 list-none p-0 text-sm">
            <li v-for="p in day.summary.payments" :key="p.id" class="flex items-center justify-between gap-3 border-b border-line-soft py-2.5 last:border-0">
              <span>
                <b>{{ timeOf(p.paid_at) }}</b> {{ KIND_LABEL[p.kind] }} · {{ METHOD_LABEL[p.method] }}
                <span v-if="p.description || p.appointment?.customer" class="text-muted"> · {{ p.appointment?.customer?.name ?? p.description }}</span>
              </span>
              <span class="flex items-center gap-3">
                <b :class="p.kind === 'cash_out' ? 'text-danger' : 'text-ok'">{{ p.kind === 'cash_out' ? '−' : '+' }}{{ formatHuf(p.amount_huf) }}</b>
                <button v-if="!closed" type="button" class="cursor-pointer border-0 bg-transparent text-danger" aria-label="Törlés" @click="remove(p.id)">✕</button>
              </span>
            </li>
          </ul>
        </section>
      </div>

      <div class="grid gap-5">
        <form v-if="!closed" class="card" novalidate @submit.prevent="addEntry">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Új tétel</h2>
          <FormMessage :text="entry.message.value || entry.error('register')" />
          <div class="grid gap-x-4 sm:grid-cols-2">
            <FormField label="Típus" for="kind" :error="entry.error('kind')">
              <select id="kind" v-model="entry.values.kind" class="input"><option v-for="(l, k) in KIND_LABEL" :key="k" :value="k">{{ l }}</option></select>
            </FormField>
            <FormField v-if="entry.values.kind === 'income'" label="Fizetési mód" for="method" :error="entry.error('method')">
              <select id="method" v-model="entry.values.method" class="input"><option v-for="(l, k) in METHOD_LABEL" :key="k" :value="k">{{ l }}</option></select>
            </FormField>
            <FormField label="Összeg (Ft)" for="amount" :error="entry.error('amount_huf')"><input id="amount" v-model.number="entry.values.amount_huf" class="input" type="number" min="1" /></FormField>
            <FormField label="Megjegyzés" for="desc" :error="entry.error('description')"><input id="desc" v-model="entry.values.description" class="input" /></FormField>
          </div>
          <template v-if="day.invoicing_ready && entry.values.kind === 'income'">
            <label class="mb-3 flex items-center gap-2 text-sm"><input v-model="entry.values.issue_document" type="checkbox" class="size-[18px] accent-brand" /> Bizonylat (számla / nyugta) kiállítása</label>
            <div v-if="entry.values.issue_document" class="grid gap-x-4 sm:grid-cols-3">
              <FormField label="Vevő neve" for="icn" :error="entry.error('customer_name')"><input id="icn" v-model="entry.values.customer_name" class="input" /></FormField>
              <FormField label="Vevő e-mail" for="ice" :error="entry.error('customer_email')"><input id="ice" v-model="entry.values.customer_email" class="input" type="email" /></FormField>
              <FormField label="ÁFA" for="ivat" :error="entry.error('vat')"><select id="ivat" v-model="entry.values.vat" class="input"><option value="">Alapért. ({{ day.default_vat }})</option><option v-for="c in day.vat_codes" :key="c" :value="c">{{ c }}</option></select></FormField>
            </div>
          </template>
          <button type="submit" class="btn-primary" :disabled="entry.busy.value">Rögzítés</button>
        </form>

        <section class="card">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Napi zárás</h2>
          <template v-if="day.summary.closure">
            <p class="text-sm">Leszámolt készpénz: <b>{{ formatHuf(day.summary.closure.counted_cash_huf) }}</b> · eltérés: <b :class="day.summary.closure.difference_huf !== 0 ? 'text-danger' : 'text-ok'">{{ formatHuf(day.summary.closure.difference_huf) }}</b></p>
            <p v-if="day.summary.closure.note" class="text-sm text-muted">{{ day.summary.closure.note }}</p>
          </template>
          <form v-else novalidate @submit.prevent="close">
            <FormField label="Leszámolt készpénz (Ft)" for="counted" hint="Várt: a fenti összesítő szerint."><input id="counted" v-model.number="countedCash" class="input" type="number" min="0" /></FormField>
            <FormField label="Megjegyzés" for="cnote"><input id="cnote" v-model="closeNote" class="input" /></FormField>
            <button type="submit" class="btn-primary">Nap lezárása</button>
          </form>
        </section>

        <section v-if="day.recent_closures.length" class="card">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Korábbi zárások</h2>
          <ul class="m-0 list-none p-0 text-sm">
            <li v-for="c in day.recent_closures" :key="c.id" class="flex justify-between border-b border-line-soft py-2 last:border-0">
              <button type="button" class="cursor-pointer border-0 bg-transparent p-0 font-semibold text-brand" @click="date = c.date">{{ c.date }}</button>
              <span>{{ formatHuf(c.counted_cash_huf) }} <span :class="c.difference_huf !== 0 ? 'text-danger' : 'text-muted'">({{ c.difference_huf > 0 ? '+' : '' }}{{ c.difference_huf }})</span></span>
            </li>
          </ul>
        </section>
      </div>
    </div>
  </template>
</template>
