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
    <div class="d-grid ga-5 cols-lg-3">
      <v-card tag="section" v-for="p in data.periods" :key="p.label" class="pa-6">
        <h2 class="mb-0 mt-0 font-display text-title-large font-weight-bold">{{ p.label }}<span v-if="p.partial" class="ms-2 text-body-small font-weight-medium text-medium-emphasis">(hátralévő rész)</span></h2>
        <p class="mb-4 mt-0 text-body-small text-medium-emphasis">{{ p.from }} – {{ p.to }}</p>

        <div class="mb-1 d-flex justify-space-between text-body-medium"><span class="font-weight-medium text-success">Befolyó</span><b>{{ formatHuf(p.inflow.total_huf) }}</b></div>
        <div class="mb-3 h-2 rounded-pill bg-surface-variant"><div class="h-2 rounded-pill bg-success" :style="{ width: (p.inflow.total_huf / max(data) * 100) + '%' }" /></div>
        <ul class="mb-4 mt-0 list-none pa-0 text-body-medium text-medium-emphasis">
          <li class="d-flex justify-space-between"><span>Szolgáltatások ({{ p.inflow.services_source === 'booked' ? 'lefoglalt' : 'átlag' }})</span><span>{{ formatHuf(p.inflow.services_huf) }}</span></li>
          <li class="d-flex justify-space-between"><span>Esedékes számlák</span><span>{{ formatHuf(p.inflow.receivables_huf) }}</span></li>
          <li class="d-flex justify-space-between"><span>Termékek (átlag)</span><span>{{ formatHuf(p.inflow.products_huf) }}</span></li>
          <li class="d-flex justify-space-between"><span>Bérletek (átlag)</span><span>{{ formatHuf(p.inflow.passes_huf) }}</span></li>
        </ul>

        <div class="mb-1 d-flex justify-space-between text-body-medium"><span class="font-weight-medium text-error">Kiadás</span><b>{{ formatHuf(p.outflow.total_huf) }}</b></div>
        <div class="mb-3 h-2 rounded-pill bg-surface-variant"><div class="h-2 rounded-pill bg-error" :style="{ width: (p.outflow.total_huf / max(data) * 100) + '%' }" /></div>
        <ul class="mb-4 mt-0 list-none pa-0 text-body-medium text-medium-emphasis">
          <li class="d-flex justify-space-between"><span>Ismétlődő kiadások</span><span>{{ formatHuf(p.outflow.recurring_huf) }}</span></li>
          <li class="d-flex justify-space-between"><span>Egyéb kiadások (átlag)</span><span>{{ formatHuf(p.outflow.other_expenses_huf) }}</span></li>
          <li class="d-flex justify-space-between"><span>Bérek</span><span>{{ formatHuf(p.outflow.payroll_huf) }}</span></li>
          <li class="d-flex justify-space-between"><span>Leadott beszerzések</span><span>{{ formatHuf(p.outflow.purchases_huf) }}</span></li>
        </ul>

        <div class="d-flex justify-space-between border-t bc-soft pt-3 font-display text-title-medium font-weight-bold" :class="p.net_huf < 0 ? 'text-error' : 'text-success'"><span>Egyenleg</span><span>{{ formatHuf(p.net_huf) }}</span></div>
      </v-card>
    </div>

    <p class="mt-5 text-body-medium text-medium-emphasis">
      Feltevések: megjelenési arány {{ data.assumptions.show_rate }}% (az elmúlt 90 nap), havi átlagok az elmúlt {{ data.assumptions.history_months }} hónapból –
      szolgáltatás {{ formatHuf(data.assumptions.avg_services_huf) }}, termék {{ formatHuf(data.assumptions.avg_products_huf) }}, bérlet {{ formatHuf(data.assumptions.avg_passes_huf) }},
      egyéb kiadás {{ formatHuf(data.assumptions.avg_other_expenses_huf) }}.
    </p>
  </template>
</template>
