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

  <p v-if="error" class="mb-4 rounded-xl bg-danger-soft px-4 py-3 text-sm font-semibold text-danger" role="alert">{{ error }}</p>
  <LoadingSpinner v-if="!data && !error" />
  <p v-else-if="data && !data.connected" class="card max-w-[640px] text-muted">
    Még nincs összekötve a Stripe-fiókod. Az online fizetés beállítása után itt látod az utalásokat.
    <RouterLink :to="`/business/${businessId}/payment-settings`" class="font-semibold text-brand">Fizetési beállítások →</RouterLink>
  </p>
  <p v-else-if="data && data.payouts.length === 0" class="card text-muted">Még nem érkezett kifizetés.</p>

  <div v-else-if="data" class="grid items-start gap-5 lg:grid-cols-[320px_1fr]">
    <ul class="card m-0 list-none !p-2">
      <li v-for="p in data.payouts" :key="p.id">
        <button type="button" class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-xl border-0 px-3.5 py-3 text-left text-sm"
          :class="p.id === data.selected ? 'bg-brand-soft font-bold text-brand' : 'bg-transparent text-ink'" :disabled="loading" @click="load(p.id)">
          <span>{{ p.arrival_date }}<span class="block text-xs font-normal text-muted">{{ STATUS[p.status] ?? p.status }}</span></span>
          <b>{{ formatHuf(p.amount_huf) }}</b>
        </button>
      </li>
    </ul>

    <section v-if="data.detail" class="min-w-0">
      <div class="mb-4 grid gap-3 sm:grid-cols-4">
        <div class="card !p-4"><div class="text-xs font-semibold text-muted">Bruttó</div><div class="font-display text-lg font-extrabold">{{ formatHuf(data.detail.totals.gross_huf) }}</div></div>
        <div class="card !p-4"><div class="text-xs font-semibold text-muted">Díjak</div><div class="font-display text-lg font-extrabold">{{ formatHuf(data.detail.totals.fee_huf) }}</div></div>
        <div class="card !p-4"><div class="text-xs font-semibold text-muted">Nettó (utalt)</div><div class="font-display text-lg font-extrabold">{{ formatHuf(data.detail.totals.net_huf) }}</div></div>
        <div class="card !p-4"><div class="text-xs font-semibold text-muted">Azonosítatlan</div><div class="font-display text-lg font-extrabold" :class="data.detail.totals.unmatched ? 'text-danger' : ''">{{ data.detail.totals.unmatched }} tétel</div></div>
      </div>
      <p v-if="data.detail.lines.length === 0" class="card text-muted">Ennek a kifizetésnek nincsenek tételei.</p>
      <div v-else class="card overflow-x-auto !p-0">
        <table class="w-full border-collapse text-left text-sm">
          <thead><tr class="border-b border-line-soft text-muted"><th class="px-4 py-3 font-semibold">Tétel</th><th class="px-4 py-3 font-semibold">Bruttó</th><th class="px-4 py-3 font-semibold">Díj</th><th class="px-4 py-3 font-semibold">Nettó</th><th class="px-4 py-3 font-semibold">Bizonylat</th></tr></thead>
          <tbody>
            <tr v-for="l in svcItems" :key="l.id" class="border-b border-line-soft last:border-0">
              <td class="px-4 py-3">
                <template v-if="l.match">
                  <RouterLink :to="l.match.type === 'appointment' ? `/business/${businessId}/appointments/${l.match.id}` : `/business/${businessId}/passes`" class="font-semibold text-brand">{{ l.match.label }}</RouterLink>
                  <span v-if="l.match.refunded" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">visszatérítve</span>
                  <div class="text-xs text-muted">{{ l.match.date }}</div>
                </template>
                <template v-else>
                  <span :class="l.type === 'payment' ? 'font-semibold text-danger' : ''">{{ TYPE[l.type] ?? l.type }}{{ l.type === 'payment' ? ' – azonosítatlan' : '' }}</span>
                  <div class="text-xs text-muted">{{ l.description }} {{ l.created }}</div>
                </template>
              </td>
              <td class="px-4 py-3">{{ formatHuf(l.amount_huf) }}</td>
              <td class="px-4 py-3">{{ formatHuf(l.fee_huf) }}</td>
              <td class="px-4 py-3 font-semibold">{{ formatHuf(l.net_huf) }}</td>
              <td class="px-4 py-3">{{ l.match?.document_number ?? '–' }}</td>
            </tr>
          </tbody>
        </table>
        <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="tétel" @change="svcPage = $event" />
      </div>
    </section>
  </div>
</template>
