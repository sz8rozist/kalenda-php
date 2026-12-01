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
      <input v-model="month" type="month" class="input !w-44" aria-label="Hónap" />
      <a :href="`/api/v1/businesses/${businessId}/reports/accounting/download?month=${month}`" class="btn-primary no-underline">Letöltés (ZIP)</a>
    </template>
  </PageHeader>

  <LoadingSpinner v-if="!report" />
  <template v-else>
    <div class="mb-6 grid gap-3 sm:grid-cols-4">
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Bruttó bevétel</div><div class="font-display text-xl font-extrabold">{{ formatHuf(report.revenue.gross_total_huf) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Kiadások</div><div class="font-display text-xl font-extrabold">{{ formatHuf(report.expenses_total_huf) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Eredmény</div><div class="font-display text-xl font-extrabold" :class="report.result_huf < 0 ? 'text-danger' : 'text-ok'">{{ formatHuf(report.result_huf) }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Kintlévőség hónap végén</div><div class="font-display text-xl font-extrabold">{{ formatHuf(report.receivables_at_month_end_huf) }}</div></div>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-2">
      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Bevétel</h2>
        <ul class="m-0 list-none p-0 text-sm">
          <li class="flex justify-between border-b border-line-soft py-2"><span>Szolgáltatás (megtartott foglalások)</span><b>{{ formatHuf(report.revenue.services_huf) }}</b></li>
          <li class="flex justify-between border-b border-line-soft py-2 text-muted"><span>ebből bérlettel fedezett</span><span>{{ formatHuf(report.revenue.services_pass_covered_huf) }}</span></li>
          <li class="flex justify-between border-b border-line-soft py-2"><span>Megtartott előleg</span><b>{{ formatHuf(report.revenue.retained_deposits_huf) }}</b></li>
          <li class="flex justify-between border-b border-line-soft py-2"><span>Termékeladás</span><b>{{ formatHuf(report.revenue.products_huf) }}</b></li>
          <li class="flex justify-between border-b border-line-soft py-2"><span>Bérlet / utalvány eladás</span><b>{{ formatHuf(report.revenue.passes_sold_huf) }}</b></li>
          <li class="flex justify-between py-2"><span>Online előleg (Stripe, tájékoztató)</span><span>{{ formatHuf(report.revenue.online_deposits_huf) }}</span></li>
        </ul>
        <h3 class="mb-2 mt-4 font-display text-base font-bold">Pénztár – fizetési módok</h3>
        <ul class="m-0 list-none p-0 text-sm text-muted">
          <li v-for="(amount, m) in report.revenue.register_by_method" :key="m" class="flex justify-between py-1"><span>{{ METHOD_LABEL[m] ?? m }}</span><span>{{ formatHuf(amount) }}</span></li>
        </ul>
      </section>

      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">ÁFA (tájékoztató)</h2>
        <p class="mt-0 text-sm">Kulcs: <b>{{ report.vat.code }}</b> · nettó {{ formatHuf(report.vat.net_huf) }} · ÁFA {{ formatHuf(report.vat.vat_huf) }}</p>
        <ul v-if="report.vat.lines.length > 1" class="m-0 mb-4 list-none p-0 text-sm text-muted">
          <li v-for="l in report.vat.lines" :key="l.code" class="flex justify-between py-1"><span>{{ l.code }}</span><span>{{ formatHuf(l.gross_huf) }} → {{ formatHuf(l.net_huf) }} + {{ formatHuf(l.vat_huf) }}</span></li>
        </ul>
        <h2 class="mb-3 mt-4 font-display text-xl font-bold">Kiadások kategóriánként</h2>
        <p v-if="!Object.keys(report.expenses_by_category).length" class="text-sm text-muted">Nincs kiadás ebben a hónapban.</p>
        <ul v-else class="m-0 list-none p-0 text-sm">
          <li v-for="(amount, c) in report.expenses_by_category" :key="c" class="flex justify-between border-b border-line-soft py-2 last:border-0"><span>{{ String(c).replace('_', ' ') }}</span><b>{{ formatHuf(amount) }}</b></li>
        </ul>
        <p class="mb-0 mt-4 text-sm text-muted">Becsült bérköltség: {{ report.payroll_estimate_huf === null ? '–' : formatHuf(report.payroll_estimate_huf) }} · anyagfelhasználás: {{ formatHuf(report.material_cost_huf) }}</p>
      </section>
    </div>

    <h2 class="mb-3 mt-8 font-display text-xl font-bold">Bizonylatok ({{ report.documents.length }}, összesen {{ formatHuf(report.documents_total_huf) }}{{ report.documents_cancelled_count ? `, ebből ${report.documents_cancelled_count} sztornózva` : '' }})</h2>
    <p v-if="report.documents.length === 0" class="card text-muted">Nincs bizonylat ebben a hónapban.</p>
    <div v-else class="card overflow-x-auto !p-0">
      <table class="w-full border-collapse text-left text-sm">
        <thead><tr class="border-b border-line-soft text-muted"><th class="px-4 py-3 font-semibold">Dátum</th><th class="px-4 py-3 font-semibold">Sorszám</th><th class="px-4 py-3 font-semibold">Típus</th><th class="px-4 py-3 font-semibold">Forrás</th><th class="px-4 py-3 font-semibold">Vevő</th><th class="px-4 py-3 font-semibold">Összeg</th></tr></thead>
        <tbody>
          <tr v-for="(d, i) in svcItems" :key="i" class="border-b border-line-soft last:border-0" :class="{ 'text-muted line-through': d.cancelled }">
            <td class="px-4 py-3">{{ d.date }}</td><td class="px-4 py-3">{{ d.number ?? '–' }}</td><td class="px-4 py-3">{{ docType(d) }}</td><td class="px-4 py-3">{{ d.source }}</td><td class="px-4 py-3">{{ d.customer }}</td><td class="px-4 py-3">{{ formatHuf(d.amount_huf) }}</td>
          </tr>
        </tbody>
      </table>
      <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="bizonylat" @change="svcPage = $event" />
    </div>
  </template>
</template>
