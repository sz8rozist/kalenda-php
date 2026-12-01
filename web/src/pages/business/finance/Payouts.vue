<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import { usePaged } from '@/composables/usePaged'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { formatHuf } from '@/types/offering'
import { onMounted, ref, computed } from 'vue'
import { useRoute } from 'vue-router'

interface Payout { id: string; amount_huf: number; status: string; arrival_date: string; created: string }
interface Line {
  id: string
  type: string
  amount_huf: number
  fee_huf: number
  net_huf: number
  created: string
  description: string | null
  match: { type: 'appointment' | 'pass'; id: number; label: string; date: string | null; document_number: string | null; refunded: boolean } | null
}
interface Overview {
  connected: boolean
  payouts: Payout[]
  selected: string | null
  detail: { lines: Line[]; totals: { gross_huf: number; fee_huf: number; net_huf: number; unmatched: number } } | null
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}/reports/payouts`
const data = ref<Overview | null>(null)
const loading = ref(false)
const error = ref('')

async function load(payout?: string) {
  loading.value = true
  error.value = ''
  try {
    data.value = await api<Overview>(payout ? `${base}?payout=${encodeURIComponent(payout)}` : base)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'A kifizetések nem tölthetők be.'
  } finally {
    loading.value = false
  }
}
onMounted(() => load())

const STATUS: Record<string, string> = { paid: 'megérkezett', pending: 'úton', in_transit: 'úton', canceled: 'megszakítva', failed: 'sikertelen' }
const TYPE: Record<string, string> = { payment: 'Fizetés', refund: 'Visszatérítés', adjustment: 'Korrekció', charge: 'Fizetés', stripe_fee: 'Stripe díj' }

// Kliensoldali lapozás (a szerver az egész listát adja)
const { page: svcPage, items: svcItems, total: svcTotal, totalPages: svcPages } = usePaged(computed(() => data.value?.detail?.lines), 20)
</script>

<template>
  <PageHeader title="Stripe-kifizetések" subtitle="A bankszámládra érkezett utalások, tételesen a foglalásokhoz és bérletekhez párosítva – a könyveléshez." />

  <p v-if="error" class="mb-4 rounded-lg bg-danger-soft px-4 py-3 text-body-medium font-weight-medium text-error" role="alert">{{ error }}</p>
  <LoadingSpinner v-if="!data && !error" />
  <v-card tag="p" v-else-if="data && !data.connected" class="mw-640 text-medium-emphasis pa-6">
    Még nincs összekötve a Stripe-fiókod. Az online fizetés beállítása után itt látod az utalásokat.
    <RouterLink :to="`/business/${businessId}/payment-settings`" class="font-weight-medium text-primary">Fizetési beállítások →</RouterLink>
  </v-card>
  <v-card tag="p" v-else-if="data && data.payouts.length === 0" class="text-medium-emphasis pa-6">Még nem érkezett kifizetés.</v-card>

  <div v-else-if="data" class="d-grid align-start ga-5 cols-lg-split-b">
    <v-card tag="ul" class="ma-0 list-none pa-2">
      <li v-for="p in data.payouts" :key="p.id">
        <button type="button" class="d-flex w-100 cursor-pointer align-center justify-space-between ga-3 rounded-lg border-0 px-4 py-3 text-left text-body-medium"
          :class="p.id === data.selected ? 'bg-brand-soft font-weight-bold text-primary' : 'bg-transparent'" :disabled="loading" @click="load(p.id)">
          <span>{{ p.arrival_date }}<span class="d-block text-body-small font-weight-regular text-medium-emphasis">{{ STATUS[p.status] ?? p.status }}</span></span>
          <b>{{ formatHuf(p.amount_huf) }}</b>
        </button>
      </li>
    </v-card>

    <section v-if="data.detail" class="min-w-0">
      <div class="mb-4 d-grid ga-3 cols-sm-4">
        <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Bruttó</div><div class="font-display text-title-medium font-weight-bold">{{ formatHuf(data.detail.totals.gross_huf) }}</div></v-card>
        <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Díjak</div><div class="font-display text-title-medium font-weight-bold">{{ formatHuf(data.detail.totals.fee_huf) }}</div></v-card>
        <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Nettó (utalt)</div><div class="font-display text-title-medium font-weight-bold">{{ formatHuf(data.detail.totals.net_huf) }}</div></v-card>
        <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Azonosítatlan</div><div class="font-display text-title-medium font-weight-bold" :class="data.detail.totals.unmatched ? 'text-error' : ''">{{ data.detail.totals.unmatched }} tétel</div></v-card>
      </div>
      <v-card tag="p" v-if="data.detail.lines.length === 0" class="text-medium-emphasis pa-6">Ennek a kifizetésnek nincsenek tételei.</v-card>
      <v-card v-else class="overflow-x-auto pa-0">
        <v-table density="comfortable">
          <thead><tr class="border-b bc-soft text-medium-emphasis"><th class="px-4 py-3 font-weight-medium">Tétel</th><th class="px-4 py-3 font-weight-medium">Bruttó</th><th class="px-4 py-3 font-weight-medium">Díj</th><th class="px-4 py-3 font-weight-medium">Nettó</th><th class="px-4 py-3 font-weight-medium">Bizonylat</th></tr></thead>
          <tbody>
            <tr v-for="l in svcItems" :key="l.id" class="border-b bc-soft last-nb">
              <td class="px-4 py-3">
                <template v-if="l.match">
                  <RouterLink :to="l.match.type === 'appointment' ? `/business/${businessId}/appointments/${l.match.id}` : `/business/${businessId}/passes`" class="font-weight-medium text-primary">{{ l.match.label }}</RouterLink>
                  <span v-if="l.match.refunded" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">visszatérítve</span>
                  <div class="text-body-small text-medium-emphasis">{{ l.match.date }}</div>
                </template>
                <template v-else>
                  <span :class="l.type === 'payment' ? 'font-weight-medium text-error' : ''">{{ TYPE[l.type] ?? l.type }}{{ l.type === 'payment' ? ' – azonosítatlan' : '' }}</span>
                  <div class="text-body-small text-medium-emphasis">{{ l.description }} {{ l.created }}</div>
                </template>
              </td>
              <td class="px-4 py-3">{{ formatHuf(l.amount_huf) }}</td>
              <td class="px-4 py-3">{{ formatHuf(l.fee_huf) }}</td>
              <td class="px-4 py-3 font-weight-medium">{{ formatHuf(l.net_huf) }}</td>
              <td class="px-4 py-3">{{ l.match?.document_number ?? '–' }}</td>
            </tr>
          </tbody>
        </v-table>
        <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="tétel" @change="svcPage = $event" />
      </v-card>
    </section>
  </div>
</template>
