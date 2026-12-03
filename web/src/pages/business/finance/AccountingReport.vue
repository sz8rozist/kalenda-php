<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import { usePaged } from '@/composables/usePaged'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { METHOD_LABEL } from '@/types/finance'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, watch, computed } from 'vue'
import { useRoute } from 'vue-router'

interface Doc {
  date: string
  number: string | null
  kind: string
  role: string
  source: string
  customer: string | null
  amount_huf: number
  paid: boolean
  cancelled: boolean
}
interface Report {
  month: string
  business: { name: string; vat: string }
  revenue: { services_huf: number; services_pass_covered_huf: number; retained_deposits_huf: number; products_huf: number; passes_sold_huf: number; vouchers_sold_huf: number; voucher_vat_mode: string; gross_total_huf: number; online_deposits_huf: number; register_by_method: Record<string, number> }
  vat: { code: string; rate: number; net_huf: number; vat_huf: number; lines: { code: string; rate: number; gross_huf: number; net_huf: number; vat_huf: number }[] }
  documents: Doc[]
  documents_total_huf: number
  documents_cancelled_count: number
  expenses_by_category: Record<string, number>
  expenses_total_huf: number
  payroll_estimate_huf: number | null
  material_cost_huf: number
  receivables_at_month_end_huf: number
  result_huf: number
}

const route = useRoute()
const businessId = route.params.businessId
const prev = new Date()
prev.setDate(1)
prev.setMonth(prev.getMonth() - 1)
const month = ref(`${prev.getFullYear()}-${String(prev.getMonth() + 1).padStart(2, '0')}`)
const report = ref<Report | null>(null)

async function load() {
  report.value = await api<Report>(`/businesses/${businessId}/reports/accounting?month=${month.value}`)
}
onMounted(load)
watch(month, load)

const docType = (d: Doc) => (d.kind === 'receipt' ? 'nyugta' : d.role === 'deposit' ? 'előlegszámla' : d.role === 'final' ? 'végszámla' : 'számla')

// Kliensoldali lapozás (a szerver az egész listát adja)
const { page: svcPage, items: svcItems, total: svcTotal, totalPages: svcPages } = usePaged(computed(() => report.value?.documents), 20)
</script>

<template>
  <PageHeader title="Könyvelői riport" subtitle="Havi összesítő a könyvelőnek – nem könyvelés és nem bevallás.">
    <template #actions>
      <v-text-field density="compact" hide-details type="month" label="Hónap" v-model="month" aria-label="Hónap" class="w-44 mt-0" />
      <v-btn color="primary" :href="`/api/v1/businesses/${businessId}/reports/accounting/download?month=${month}`">Letöltés (ZIP)</v-btn>
    </template>
  </PageHeader>

  <LoadingSpinner v-if="!report" />
  <template v-else>
    <div class="mb-6 d-grid ga-3 cols-sm-4">
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Bruttó bevétel</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(report.revenue.gross_total_huf) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Kiadások</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(report.expenses_total_huf) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Eredmény</div><div class="font-display text-title-large font-weight-bold" :class="report.result_huf < 0 ? 'text-error' : 'text-success'">{{ formatHuf(report.result_huf) }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Kintlévőség hónap végén</div><div class="font-display text-title-large font-weight-bold">{{ formatHuf(report.receivables_at_month_end_huf) }}</div></v-card>
    </div>

    <div class="d-grid align-start ga-5 cols-lg-2">
      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Bevétel</h2>
        <ul class="ma-0 list-none pa-0 text-body-medium">
          <li class="d-flex justify-space-between border-b bc-soft py-2"><span>Szolgáltatás (megtartott foglalások)</span><b>{{ formatHuf(report.revenue.services_huf) }}</b></li>
          <li class="d-flex justify-space-between border-b bc-soft py-2 text-medium-emphasis"><span>ebből bérlettel fedezett</span><span>{{ formatHuf(report.revenue.services_pass_covered_huf) }}</span></li>
          <li class="d-flex justify-space-between border-b bc-soft py-2"><span>Megtartott előleg</span><b>{{ formatHuf(report.revenue.retained_deposits_huf) }}</b></li>
          <li class="d-flex justify-space-between border-b bc-soft py-2"><span>Termékeladás</span><b>{{ formatHuf(report.revenue.products_huf) }}</b></li>
          <li class="d-flex justify-space-between border-b bc-soft py-2"><span>Bérlet / utalvány eladás</span><b>{{ formatHuf(report.revenue.passes_sold_huf) }}</b></li>
          <li class="d-flex justify-space-between py-2"><span>Online előleg (Stripe, tájékoztató)</span><span>{{ formatHuf(report.revenue.online_deposits_huf) }}</span></li>
        </ul>
        <h3 class="mb-2 mt-4 font-display text-body-large font-weight-bold">Pénztár – fizetési módok</h3>
        <ul class="ma-0 list-none pa-0 text-body-medium text-medium-emphasis">
          <li v-for="(amount, m) in report.revenue.register_by_method" :key="m" class="d-flex justify-space-between py-1"><span>{{ METHOD_LABEL[m] ?? m }}</span><span>{{ formatHuf(amount) }}</span></li>
        </ul>
      </v-card>

      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">ÁFA (tájékoztató)</h2>
        <p class="mt-0 text-body-medium">Kulcs: <b>{{ report.vat.code }}</b> · nettó {{ formatHuf(report.vat.net_huf) }} · ÁFA {{ formatHuf(report.vat.vat_huf) }}</p>
        <ul v-if="report.vat.lines.length > 1" class="ma-0 mb-4 list-none pa-0 text-body-medium text-medium-emphasis">
          <li v-for="l in report.vat.lines" :key="l.code" class="d-flex justify-space-between py-1"><span>{{ l.code }}</span><span>{{ formatHuf(l.gross_huf) }} → {{ formatHuf(l.net_huf) }} + {{ formatHuf(l.vat_huf) }}</span></li>
        </ul>
        <h2 class="mb-3 mt-4 font-display text-title-large font-weight-bold">Kiadások kategóriánként</h2>
        <p v-if="!Object.keys(report.expenses_by_category).length" class="text-body-medium text-medium-emphasis">Nincs kiadás ebben a hónapban.</p>
        <ul v-else class="ma-0 list-none pa-0 text-body-medium">
          <li v-for="(amount, c) in report.expenses_by_category" :key="c" class="d-flex justify-space-between border-b bc-soft py-2 last-nb"><span>{{ String(c).replace('_', ' ') }}</span><b>{{ formatHuf(amount) }}</b></li>
        </ul>
        <p class="mb-0 mt-4 text-body-medium text-medium-emphasis">Becsült bérköltség: {{ report.payroll_estimate_huf === null ? '–' : formatHuf(report.payroll_estimate_huf) }} · anyagfelhasználás: {{ formatHuf(report.material_cost_huf) }}</p>
      </v-card>
    </div>

    <h2 class="mb-3 mt-8 font-display text-title-large font-weight-bold">Bizonylatok ({{ report.documents.length }}, összesen {{ formatHuf(report.documents_total_huf) }}{{ report.documents_cancelled_count ? `, ebből ${report.documents_cancelled_count} sztornózva` : '' }})</h2>
    <v-card tag="p" v-if="report.documents.length === 0" class="text-medium-emphasis pa-6">Nincs bizonylat ebben a hónapban.</v-card>
    <v-card v-else class="overflow-x-auto pa-0">
      <v-table density="comfortable">
        <thead><tr class="border-b bc-soft text-medium-emphasis"><th class="px-4 py-3 font-weight-medium">Dátum</th><th class="px-4 py-3 font-weight-medium">Sorszám</th><th class="px-4 py-3 font-weight-medium">Típus</th><th class="px-4 py-3 font-weight-medium">Forrás</th><th class="px-4 py-3 font-weight-medium">Vevő</th><th class="px-4 py-3 font-weight-medium">Összeg</th></tr></thead>
        <tbody>
          <tr v-for="(d, i) in svcItems" :key="i" class="border-b bc-soft last-nb" :class="{ 'text-medium-emphasis text-decoration-line-through': d.cancelled }">
            <td class="px-4 py-3">{{ d.date }}</td><td class="px-4 py-3">{{ d.number ?? '–' }}</td><td class="px-4 py-3">{{ docType(d) }}</td><td class="px-4 py-3">{{ d.source }}</td><td class="px-4 py-3">{{ d.customer }}</td><td class="px-4 py-3">{{ formatHuf(d.amount_huf) }}</td>
          </tr>
        </tbody>
      </v-table>
      <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="bizonylat" @change="svcPage = $event" />
    </v-card>
  </template>
</template>
