<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { dateOf, timeOf } from '@/lib/dates'
import { hoursText, type TimesheetListing, type TimesheetRow } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`

const month = ref((route.query.month as string) || new Date().toISOString().slice(0, 7))
const data = ref<TimesheetListing | null>(null)
const message = ref('')
const error = ref('')
const showEntry = ref(false)
const entryId = ref<number | null>(null)
const payFor = ref<TimesheetRow | null>(null)

const entry = useForm({ staff_id: null as number | null, clock_in_at: '', clock_out_at: '', break_minutes: 0 as number | null, note: '' })
const pay = useForm({ pay_type: '', pay_rate_huf: null as number | null, hours_source: 'clock', service_commission_percent: null as number | null, product_commission_percent: null as number | null })

async function load() {
  data.value = await api<TimesheetListing>(`${base}/timesheet?month=${month.value}&size=100`)
}
onMounted(load)
watch(month, load)

const closed = () => !!data.value?.summary.closed_at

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

const clockIn = (r: TimesheetRow) => run(() => api(`${base}/staff/${r.staff_id}/clock-in`, { method: 'POST' }), `${r.name} becsekkolt.`)
const clockOut = (r: TimesheetRow) => run(() => api(`${base}/staff/${r.staff_id}/clock-out`, { method: 'POST' }), `${r.name} kicsekkolt.`)
const closeMonth = () => (window.confirm('Lezárod a hónapot? A pillanatkép rögzül, a műszakok nem módosíthatók.') ? run(() => api(`${base}/timesheet/close`, { method: 'POST', json: { month: month.value } }), 'A hónap lezárva.') : undefined)
const reopenMonth = () => (window.confirm('Feloldod a lezárást?') ? run(() => api(`${base}/timesheet/reopen`, { method: 'POST', json: { month: month.value } }), 'A lezárás feloldva.') : undefined)
const bookExpenses = () =>
  run(async () => {
    const r = await api<{ created: number; skipped: number }>(`${base}/timesheet/book-expenses`, { method: 'POST', json: { month: month.value } })
    message.value = `Bér-kiadás rögzítve: ${r.created} új, ${r.skipped} már szerepelt.`
  }, '')

function newEntry() {
  entryId.value = null
  Object.assign(entry.values, { staff_id: data.value?.staff_options.find((s) => s.is_active)?.id ?? null, clock_in_at: `${month.value}-01T08:00`, clock_out_at: `${month.value}-01T16:00`, break_minutes: 0, note: '' })
  showEntry.value = true
}
function editEntry(e: TimesheetListing['entries']['content'][number]) {
  entryId.value = e.id
  Object.assign(entry.values, { staff_id: e.staff?.id ?? null, clock_in_at: e.clock_in_at.slice(0, 16), clock_out_at: (e.clock_out_at ?? '').slice(0, 16), break_minutes: e.break_minutes, note: e.note ?? '' })
  showEntry.value = true
}
async function saveEntry() {
  const v = entry.values
  const ok = await entry.submit(async () => {
    await api(entryId.value ? `${base}/time-entries/${entryId.value}` : `${base}/time-entries`, {
      method: entryId.value ? 'PUT' : 'POST',
      json: { staff_id: v.staff_id, clock_in_at: v.clock_in_at, clock_out_at: v.clock_out_at, break_minutes: v.break_minutes, note: v.note || null },
    })
  })
  if (ok) {
    showEntry.value = false
    message.value = 'A műszak mentve.'
    await load()
  }
}
const removeEntry = (id: number) => (window.confirm('Törlöd a műszakot?') ? run(() => api(`${base}/time-entries/${id}`, { method: 'DELETE' }), 'Törölve.') : undefined)

function editPay(r: TimesheetRow) {
  payFor.value = r
  Object.assign(pay.values, { pay_type: r.pay_type ?? '', pay_rate_huf: r.pay_rate_huf, hours_source: r.hours_source, service_commission_percent: r.service_commission_percent, product_commission_percent: r.product_commission_percent })
}
async function savePay() {
  if (!payFor.value) return
  const v = pay.values
  const ok = await pay.submit(async () => {
    await api(`${base}/staff/${payFor.value!.staff_id}/pay`, {
      method: 'PUT',
      json: { pay_type: v.pay_type || null, pay_rate_huf: v.pay_type ? v.pay_rate_huf : null, hours_source: v.hours_source, service_commission_percent: v.service_commission_percent, product_commission_percent: v.product_commission_percent },
    })
  })
  if (ok) {
    payFor.value = null
    message.value = 'A bér-beállítás mentve.'
    await load()
  }
}
</script>

<template>
  <PageHeader title="Munkaidő és bér" subtitle="Műszakok, óraszám és becsült bér havonta.">
    <template #actions>
      <input v-model="month" type="month" class="input !w-44" aria-label="Hónap" />
      <a :href="`/api/v1${base}/timesheet/export?month=${month}`" class="btn-ghost no-underline">CSV</a>
      <button type="button" class="btn-primary" :disabled="closed()" @click="newEntry">Új műszak</button>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!data" />
  <template v-else>
    <p v-if="data.summary.closed_at" class="mb-5 rounded-xl bg-surface-2 px-4 py-3 text-sm font-semibold text-muted">
      Ez a hónap le van zárva ({{ dateOf(data.summary.closed_at) }}) – az összesítő rögzített pillanatkép.
      <button type="button" class="ml-2 cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="reopenMonth">Lezárás feloldása</button>
    </p>
    <p v-if="data.summary.totals.stale_open_count" class="mb-5 rounded-xl bg-warn-soft px-4 py-3 text-sm font-semibold text-warn">Van elfelejtett (14 órája nyitott) műszak – zárd le kicsekkolással.</p>

    <div class="mb-6 grid gap-3 sm:grid-cols-4">
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Tervezett óra</div><div class="font-display text-xl font-extrabold">{{ hoursText(data.summary.totals.planned_minutes) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Elszámolt óra</div><div class="font-display text-xl font-extrabold">{{ hoursText(data.summary.totals.worked_minutes) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Túlóra</div><div class="font-display text-xl font-extrabold">{{ hoursText(data.summary.totals.overtime_minutes) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Becsült bruttó bér</div><div class="font-display text-xl font-extrabold">{{ formatHuf(data.summary.totals.estimated_pay_huf) }}</div><div v-if="data.summary.totals.missing_pay_setup" class="text-xs text-warn">{{ data.summary.totals.missing_pay_setup }} főnél nincs bér beállítva</div></div>
    </div>

    <div class="card mb-6 overflow-x-auto !p-0">
      <table class="w-full border-collapse text-left text-sm">
        <thead><tr class="border-b border-line-soft text-muted"><th class="px-4 py-3 font-semibold">Munkatárs</th><th class="px-4 py-3 font-semibold">Tervezett</th><th class="px-4 py-3 font-semibold">Csekkolt</th><th class="px-4 py-3 font-semibold">Foglalások</th><th class="px-4 py-3 font-semibold">Elszámolt</th><th class="px-4 py-3 font-semibold">Becsült bér</th><th class="px-4 py-3" /></tr></thead>
        <tbody>
          <tr v-for="r in data.summary.rows" :key="r.staff_id" class="border-b border-line-soft last:border-0" :class="{ 'opacity-60': !r.is_active }">
            <td class="px-4 py-3"><span class="mr-2 inline-block size-3 rounded-full align-middle" :style="{ background: r.color }" /><b>{{ r.name }}</b><div v-if="r.open_since" class="text-xs" :class="r.open_is_stale ? 'font-bold text-warn' : 'text-ok'">bent van {{ timeOf(r.open_since) }} óta</div></td>
            <td class="px-4 py-3">{{ hoursText(r.planned_minutes) }}</td>
            <td class="px-4 py-3">{{ hoursText(r.clocked_minutes) }}</td>
            <td class="px-4 py-3">{{ hoursText(r.appointment_minutes) }}</td>
            <td class="px-4 py-3"><b>{{ hoursText(r.worked_minutes) }}</b><span v-if="r.overtime_minutes" class="ml-1 text-xs text-warn">(+{{ hoursText(r.overtime_minutes) }})</span></td>
            <td class="px-4 py-3">{{ r.estimated_pay_huf === null ? '–' : formatHuf(r.estimated_pay_huf) }}<div v-if="r.commission_huf" class="text-xs text-muted">ebből jutalék {{ formatHuf(r.commission_huf) }}</div></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <template v-if="!closed()">
                <button v-if="r.open_since" type="button" class="mr-3 cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="clockOut(r)">Kicsekkolás</button>
                <button v-else type="button" class="mr-3 cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="clockIn(r)">Becsekkolás</button>
              </template>
              <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="editPay(r)">Bér</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-if="!closed()" class="mb-8 flex flex-wrap gap-3">
      <button type="button" class="btn-ghost" @click="bookExpenses">Bérek könyvelése kiadásként</button>
      <button type="button" class="btn-ghost" @click="closeMonth">Hónap lezárása</button>
    </div>

    <Modal v-if="payFor" width="640px" @close="payFor = null">
    <form novalidate @submit.prevent="savePay">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">Bér – {{ payFor.name }}</h2>
      <FormMessage :text="pay.message.value" />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <FormField label="Bér típusa" for="pt" :error="pay.error('pay_type')"><select id="pt" v-model="pay.values.pay_type" class="input"><option value="">Nincs beállítva</option><option value="hourly">Órabér</option><option value="monthly">Havi fix</option></select></FormField>
        <FormField v-if="pay.values.pay_type" :label="pay.values.pay_type === 'hourly' ? 'Órabér (Ft)' : 'Havi bér (Ft)'" for="pr" :error="pay.error('pay_rate_huf')"><input id="pr" v-model.number="pay.values.pay_rate_huf" class="input" type="number" min="0" /></FormField>
        <FormField label="Óraszám forrása" for="hs" :error="pay.error('hours_source')"><select id="hs" v-model="pay.values.hours_source" class="input"><option value="clock">Csekkolás</option><option value="appointments">Foglalások alapján</option></select></FormField>
        <FormField label="Szolgáltatás-jutalék (%)" for="sc" :error="pay.error('service_commission_percent')"><input id="sc" v-model.number="pay.values.service_commission_percent" class="input" type="number" min="0" max="100" step="any" /></FormField>
        <FormField label="Termék-jutalék (%)" for="pc" :error="pay.error('product_commission_percent')"><input id="pc" v-model.number="pay.values.product_commission_percent" class="input" type="number" min="0" max="100" step="any" /></FormField>
      </div>
      <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="pay.busy.value">Mentés</button><button type="button" class="btn-ghost" @click="payFor = null">Mégse</button></div>
    </form>
    </Modal>

    <Modal v-if="showEntry" width="640px" @close="showEntry = false">
    <form novalidate @submit.prevent="saveEntry">
      <h2 class="mb-3 mt-0 font-display text-xl font-bold">{{ entryId ? 'Műszak szerkesztése' : 'Új műszak' }}</h2>
      <FormMessage :text="entry.message.value" />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <FormField label="Munkatárs" for="es" :error="entry.error('staff_id')"><select id="es" v-model="entry.values.staff_id" class="input"><option v-for="s in data.staff_options" :key="s.id" :value="s.id">{{ s.name }}</option></select></FormField>
        <FormField label="Szünet (perc)" for="eb" :error="entry.error('break_minutes')"><input id="eb" v-model.number="entry.values.break_minutes" class="input" type="number" min="0" max="720" /></FormField>
        <FormField label="Belépés" for="ei" :error="entry.error('clock_in_at')"><input id="ei" v-model="entry.values.clock_in_at" class="input" type="datetime-local" /></FormField>
        <FormField label="Kilépés" for="eo" :error="entry.error('clock_out_at')"><input id="eo" v-model="entry.values.clock_out_at" class="input" type="datetime-local" /></FormField>
      </div>
      <FormField label="Megjegyzés" for="en" :error="entry.error('note')"><input id="en" v-model="entry.values.note" class="input" /></FormField>
      <div class="flex gap-3"><button type="submit" class="btn-primary" :disabled="entry.busy.value">Mentés</button><button type="button" class="btn-ghost" @click="showEntry = false">Mégse</button></div>
    </form>
    </Modal>

    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Műszakok</h2>
    <p v-if="data.entries.content.length === 0" class="card text-muted">Ebben a hónapban nincs műszak.</p>
    <ul v-else class="m-0 grid list-none gap-2 p-0">
      <li v-for="e in data.entries.content" :key="e.id" class="card flex flex-wrap items-center justify-between gap-3 !p-3 text-sm">
        <span>
          <b>{{ e.staff?.name }}</b> · {{ dateOf(e.clock_in_at) }} {{ timeOf(e.clock_in_at) }}–{{ e.clock_out_at ? timeOf(e.clock_out_at) : 'nyitott' }}
          <span v-if="e.worked_minutes !== null" class="text-muted"> · {{ hoursText(e.worked_minutes) }}{{ e.break_minutes ? ` (szünet ${e.break_minutes} p)` : '' }}</span>
          <span v-if="e.source === 'manual'" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">kézi</span>
        </span>
        <span v-if="!closed() && e.clock_out_at" class="flex gap-4 font-semibold">
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="editEntry(e)">Szerkesztés</button>
          <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="removeEntry(e.id)">Törlés</button>
        </span>
      </li>
    </ul>
  </template>
</template>
