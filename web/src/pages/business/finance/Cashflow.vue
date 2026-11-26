<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { formatHuf } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface Period {
  label: string
  from: string
  to: string
  partial: boolean
  inflow: { booked_huf: number; booked_expected_huf: number; historic_services_huf: number; services_huf: number; services_source: 'booked' | 'history'; receivables_huf: number; products_huf: number; passes_huf: number; total_huf: number }
  outflow: { recurring_huf: number; other_expenses_huf: number; payroll_huf: number; purchases_huf: number; total_huf: number }
  net_huf: number
}
interface Cashflow {
  periods: Period[]
  assumptions: { show_rate: number; history_months: number; avg_services_huf: number; avg_products_huf: number; avg_passes_huf: number; avg_other_expenses_huf: number }
}

const route = useRoute()
const data = ref<Cashflow | null>(null)
onMounted(async () => {
  data.value = await api<Cashflow>(`/businesses/${route.params.businessId}/reports/cashflow`)
})

const max = (d: Cashflow) => Math.max(1, ...d.periods.flatMap((p) => [p.inflow.total_huf, p.outflow.total_huf]))
</script>

<template>
  <PageHeader title="Cash-flow előrejelzés" subtitle="A folyó hónap hátralévő részére és a következő két hónapra – minden szám becslés." />

  <LoadingSpinner v-if="!data" />
  <template v-else>
    <div class="grid gap-5 lg:grid-cols-3">
      <section v-for="p in data.periods" :key="p.label" class="card">
        <h2 class="mb-0 mt-0 font-display text-xl font-bold">{{ p.label }}<span v-if="p.partial" class="ml-2 text-xs font-semibold text-muted">(hátralévő rész)</span></h2>
        <p class="mb-4 mt-0 text-xs text-muted">{{ p.from }} – {{ p.to }}</p>

        <div class="mb-1 flex justify-between text-sm"><span class="font-semibold text-ok">Befolyó</span><b>{{ formatHuf(p.inflow.total_huf) }}</b></div>
        <div class="mb-3 h-2 rounded-full bg-surface-2"><div class="h-2 rounded-full bg-ok" :style="{ width: (p.inflow.total_huf / max(data) * 100) + '%' }" /></div>
        <ul class="mb-4 mt-0 list-none p-0 text-sm text-muted">
          <li class="flex justify-between"><span>Szolgáltatások ({{ p.inflow.services_source === 'booked' ? 'lefoglalt' : 'átlag' }})</span><span>{{ formatHuf(p.inflow.services_huf) }}</span></li>
          <li class="flex justify-between"><span>Esedékes számlák</span><span>{{ formatHuf(p.inflow.receivables_huf) }}</span></li>
          <li class="flex justify-between"><span>Termékek (átlag)</span><span>{{ formatHuf(p.inflow.products_huf) }}</span></li>
          <li class="flex justify-between"><span>Bérletek (átlag)</span><span>{{ formatHuf(p.inflow.passes_huf) }}</span></li>
        </ul>

        <div class="mb-1 flex justify-between text-sm"><span class="font-semibold text-danger">Kiadás</span><b>{{ formatHuf(p.outflow.total_huf) }}</b></div>
        <div class="mb-3 h-2 rounded-full bg-surface-2"><div class="h-2 rounded-full bg-danger" :style="{ width: (p.outflow.total_huf / max(data) * 100) + '%' }" /></div>
        <ul class="mb-4 mt-0 list-none p-0 text-sm text-muted">
          <li class="flex justify-between"><span>Ismétlődő kiadások</span><span>{{ formatHuf(p.outflow.recurring_huf) }}</span></li>
          <li class="flex justify-between"><span>Egyéb kiadások (átlag)</span><span>{{ formatHuf(p.outflow.other_expenses_huf) }}</span></li>
          <li class="flex justify-between"><span>Bérek</span><span>{{ formatHuf(p.outflow.payroll_huf) }}</span></li>
          <li class="flex justify-between"><span>Leadott beszerzések</span><span>{{ formatHuf(p.outflow.purchases_huf) }}</span></li>
        </ul>

        <div class="flex justify-between border-t border-line-soft pt-3 font-display text-lg font-extrabold" :class="p.net_huf < 0 ? 'text-danger' : 'text-ok'"><span>Egyenleg</span><span>{{ formatHuf(p.net_huf) }}</span></div>
      </section>
    </div>

    <p class="mt-5 text-sm text-muted">
      Feltevések: megjelenési arány {{ data.assumptions.show_rate }}% (az elmúlt 90 nap), havi átlagok az elmúlt {{ data.assumptions.history_months }} hónapból –
      szolgáltatás {{ formatHuf(data.assumptions.avg_services_huf) }}, termék {{ formatHuf(data.assumptions.avg_products_huf) }}, bérlet {{ formatHuf(data.assumptions.avg_passes_huf) }},
      egyéb kiadás {{ formatHuf(data.assumptions.avg_other_expenses_huf) }}.
    </p>
  </template>
</template>
