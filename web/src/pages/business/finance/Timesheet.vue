<script setup lang="ts">
import Modal from '@/components/Modal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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
      <v-text-field density="compact" hide-details type="month" label="Hónap" v-model="month" aria-label="Hónap" class="w-44 mt-0" />
      <v-btn variant="outlined" :href="`/api/v1${base}/timesheet/export?month=${month}`">CSV</v-btn>
      <v-btn color="primary" type="button" :disabled="closed()" @click="newEntry" prepend-icon="$plus">Új műszak</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!data" />
  <template v-else>
    <p v-if="data.summary.closed_at" class="mb-5 rounded-lg bg-surface-variant px-4 py-3 text-body-medium font-weight-medium text-medium-emphasis">
      Ez a hónap le van zárva ({{ dateOf(data.summary.closed_at) }}) – az összesítő rögzített pillanatkép.
      <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="reopenMonth" class="ms-2">Lezárás feloldása</v-btn>
    </p>
    <p v-if="data.summary.totals.stale_open_count" class="mb-5 rounded-lg bg-warn-soft px-4 py-3 text-body-medium font-weight-medium text-warning">Van elfelejtett (14 órája nyitott) műszak – zárd le kicsekkolással.</p>

    <div class="mb-6 d-grid ga-3 cols-sm-4">
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Tervezett óra</div><div class="font-display text-title-large font-weight-bold">{{ hoursText(data.summary.totals.planned_minutes) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Elszámolt óra</div><div class="font-display text-title-large font-weight-bold">{{ hoursText(data.summary.totals.worked_minutes) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Túlóra</div><div class="font-display text-title-large font-weight-bold">{{ hoursText(data.summary.totals.overtime_minutes) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Becsült bruttó bér</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(data.summary.totals.estimated_pay_huf) }}</div><div v-if="data.summary.totals.missing_pay_setup" class="text-body-small text-warning">{{ data.summary.totals.missing_pay_setup }} főnél nincs bér beállítva</div></v-card>
    </div>

    <v-card class="mb-6 overflow-x-auto pa-0">
      <v-table density="comfortable">
        <thead><tr class="border-b bc-soft text-medium-emphasis"><th class="px-4 py-3 font-weight-medium">Munkatárs</th><th class="px-4 py-3 font-weight-medium">Tervezett</th><th class="px-4 py-3 font-weight-medium">Csekkolt</th><th class="px-4 py-3 font-weight-medium">Foglalások</th><th class="px-4 py-3 font-weight-medium">Elszámolt</th><th class="px-4 py-3 font-weight-medium">Becsült bér</th><th class="px-4 py-3" /></tr></thead>
        <tbody>
          <tr v-for="r in data.summary.rows" :key="r.staff_id" class="border-b bc-soft last-nb" :class="{ 'op-60': !r.is_active }">
            <td class="px-4 py-3"><span class="me-2 d-inline-block sz-12 rounded-pill align-middle" :style="{ background: r.color }" /><b>{{ r.name }}</b><div v-if="r.open_since" class="text-body-small" :class="r.open_is_stale ? 'font-weight-bold text-warning' : 'text-success'">bent van {{ timeOf(r.open_since) }} óta</div></td>
            <td class="px-4 py-3">{{ hoursText(r.planned_minutes) }}</td>
            <td class="px-4 py-3">{{ hoursText(r.clocked_minutes) }}</td>
            <td class="px-4 py-3">{{ hoursText(r.appointment_minutes) }}</td>
            <td class="px-4 py-3"><b>{{ hoursText(r.worked_minutes) }}</b><span v-if="r.overtime_minutes" class="ms-1 text-body-small text-warning">(+{{ hoursText(r.overtime_minutes) }})</span></td>
            <td class="px-4 py-3">{{ r.estimated_pay_huf === null ? '–' : formatHuf(r.estimated_pay_huf) }}<div v-if="r.commission_huf" class="text-body-small text-medium-emphasis">ebből jutalék {{ formatHuf(r.commission_huf) }}</div></td>
            <td class="text-no-wrap px-4 py-3 text-right">
              <template v-if="!closed()">
                <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="r.open_since" type="button" @click="clockOut(r)" class="me-3">Kicsekkolás</v-btn>
                <v-btn variant="text" size="small" density="comfortable" color="primary" v-else type="button" @click="clockIn(r)" class="me-3">Becsekkolás</v-btn>
              </template>
              <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="editPay(r)">Bér</v-btn>
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
    <div v-if="!closed()" class="mb-8 d-flex flex-wrap ga-3">
      <v-btn variant="outlined" type="button" @click="bookExpenses">Bérek könyvelése kiadásként</v-btn>
      <v-btn variant="outlined" type="button" @click="closeMonth">Hónap lezárása</v-btn>
    </div>

    <Modal v-if="payFor" width="640px" @close="payFor = null">
    <form novalidate @submit.prevent="savePay">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Bér – {{ payFor.name }}</h2>
      <FormMessage :text="pay.message.value" />
      <div class="d-grid gc-4 cols-sm-2">
        <v-select label="Bér típusa" :error-messages="pay.error('pay_type')" id="pt" :items="[{ title: 'Nincs beállítva', value: '' }, { title: 'Órabér', value: 'hourly' }, { title: 'Havi fix', value: 'monthly' }]" v-model="pay.values.pay_type" />
        <v-text-field type="number" :label="pay.values.pay_type === 'hourly' ? 'Órabér (Ft)' : 'Havi bér (Ft)'" :error-messages="pay.error('pay_rate_huf')" id="pr" v-model.number="pay.values.pay_rate_huf" min="0" v-if="pay.values.pay_type" />
        <v-select label="Óraszám forrása" :error-messages="pay.error('hours_source')" id="hs" :items="[{ title: 'Csekkolás', value: 'clock' }, { title: 'Foglalások alapján', value: 'appointments' }]" v-model="pay.values.hours_source" />
        <v-text-field type="number" label="Szolgáltatás-jutalék (%)" :error-messages="pay.error('service_commission_percent')" id="sc" v-model.number="pay.values.service_commission_percent" min="0" max="100" step="any" />
        <v-text-field type="number" label="Termék-jutalék (%)" :error-messages="pay.error('product_commission_percent')" id="pc" v-model.number="pay.values.product_commission_percent" min="0" max="100" step="any" />
      </div>
      <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="pay.busy.value">Mentés</v-btn><v-btn variant="outlined" type="button" @click="payFor = null">Mégse</v-btn></div>
    </form>
    </Modal>

    <Modal v-if="showEntry" width="640px" @close="showEntry = false">
    <form novalidate @submit.prevent="saveEntry">
      <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">{{ entryId ? 'Műszak szerkesztése' : 'Új műszak' }}</h2>
      <FormMessage :text="entry.message.value" />
      <div class="d-grid gc-4 cols-sm-2">
        <v-select label="Munkatárs" :error-messages="entry.error('staff_id')" id="es" :items="data.staff_options" item-title="name" item-value="id" v-model="entry.values.staff_id" />
        <v-text-field type="number" label="Szünet (perc)" :error-messages="entry.error('break_minutes')" id="eb" v-model.number="entry.values.break_minutes" min="0" max="720" />
        <v-text-field type="datetime-local" label="Belépés" :error-messages="entry.error('clock_in_at')" id="ei" v-model="entry.values.clock_in_at" />
        <v-text-field type="datetime-local" label="Kilépés" :error-messages="entry.error('clock_out_at')" id="eo" v-model="entry.values.clock_out_at" />
      </div>
      <v-text-field label="Megjegyzés" :error-messages="entry.error('note')" id="en" v-model="entry.values.note" />
      <div class="d-flex ga-3"><v-btn color="primary" type="submit" :disabled="entry.busy.value">Mentés</v-btn><v-btn variant="outlined" type="button" @click="showEntry = false">Mégse</v-btn></div>
    </form>
    </Modal>

    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Műszakok</h2>
    <v-card tag="p" v-if="data.entries.content.length === 0" class="text-medium-emphasis pa-6">Ebben a hónapban nincs műszak.</v-card>
    <ul v-else class="ma-0 d-grid list-none ga-2 pa-0">
      <v-card tag="li" v-for="e in data.entries.content" :key="e.id" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-3 text-body-medium">
        <span>
          <b>{{ e.staff?.name }}</b> · {{ dateOf(e.clock_in_at) }} {{ timeOf(e.clock_in_at) }}–{{ e.clock_out_at ? timeOf(e.clock_out_at) : 'nyitott' }}
          <span v-if="e.worked_minutes !== null" class="text-medium-emphasis"> · {{ hoursText(e.worked_minutes) }}{{ e.break_minutes ? ` (szünet ${e.break_minutes} p)` : '' }}</span>
          <span v-if="e.source === 'manual'" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">kézi</span>
        </span>
        <span v-if="!closed() && e.clock_out_at" class="d-flex ga-4 font-weight-medium">
          <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" @click="editEntry(e)">Szerkesztés</v-btn>
          <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="removeEntry(e.id)">Törlés</v-btn>
        </span>
      </v-card>
    </ul>
  </template>
</template>
