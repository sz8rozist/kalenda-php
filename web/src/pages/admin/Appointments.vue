<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { STATUS_LABEL, type AppointmentStatus } from '@/types/booking'
import type { AdminAppointment, Paged } from '@/types/admin'
import { onMounted, ref, watch } from 'vue'

const rows = ref<Paged<AdminAppointment> | null>(null)
const status = ref('')
const date = ref('')
const page = ref(0)

async function load() {
  const q = new URLSearchParams({ page: String(page.value), size: '30' })
  if (status.value) q.set('status', status.value)
  if (date.value) q.set('date', date.value)
  rows.value = await api<Paged<AdminAppointment>>(`/admin/appointments?${q}`)
}
onMounted(load)
watch([status, date], () => ((page.value = 0), load()))

const go = (p: number) => ((page.value = p), load())
const stamp = (iso: string) => `${iso.slice(0, 10)} ${iso.slice(11, 16)}`
const label = (s: string) => STATUS_LABEL[s as AppointmentStatus] ?? s
const huf = (n: number | null) => (n === null ? '–' : `${n.toLocaleString('hu-HU')} Ft`)
</script>

<template>
  <PageHeader title="Foglalások" subtitle="Az összes vállalkozás foglalása, legújabb elöl." />

  <div class="mb-4 flex flex-wrap gap-3">
    <select v-model="status" class="input max-w-[220px]">
      <option value="">Minden státusz</option>
      <option v-for="(l, k) in STATUS_LABEL" :key="k" :value="k">{{ l }}</option>
    </select>
    <input v-model="date" type="date" class="input max-w-[200px]" />
    <button v-if="date" type="button" class="btn-ghost !h-10" @click="date = ''">Nap törlése</button>
  </div>

  <LoadingSpinner v-if="!rows" />
  <p v-else-if="rows.content.length === 0" class="card text-muted">Nincs találat.</p>
  <section v-else class="card overflow-x-auto">
    <table class="w-full border-collapse text-left text-sm [&_td]:px-2 [&_th]:px-2">
      <thead><tr class="text-muted"><th class="py-2">Időpont</th><th>Vállalkozás</th><th>Ügyfél</th><th>Szolgáltatás</th><th>Munkatárs</th><th>Státusz</th><th>Ár</th></tr></thead>
      <tbody>
        <tr v-for="a in rows.content" :key="a.id" class="border-t border-line-soft">
          <td class="py-2">{{ stamp(a.starts_at) }}</td>
          <td>{{ a.business?.name }}</td>
          <td>{{ a.customer }}</td>
          <td>{{ a.service }}</td>
          <td>{{ a.staff }}</td>
          <td>{{ label(a.status) }}</td>
          <td>{{ huf(a.total_price_huf) }}</td>
        </tr>
      </tbody>
    </table>
    <div v-if="rows.page.totalPages > 1" class="mt-4 flex items-center justify-between text-sm">
      <button type="button" class="btn-ghost !h-9" :disabled="page === 0" @click="go(page - 1)">← Előző</button>
      <span class="text-muted">{{ page + 1 }} / {{ rows.page.totalPages }} · {{ rows.page.totalElements }} foglalás</span>
      <button type="button" class="btn-ghost !h-9" :disabled="page + 1 >= rows.page.totalPages" @click="go(page + 1)">Következő →</button>
    </div>
  </section>
</template>
