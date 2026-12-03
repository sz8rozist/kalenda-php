<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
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

  <div class="mb-4 d-flex flex-wrap ga-3">
    <v-select density="compact" hide-details :items="[{ title: 'Minden státusz', value: '' }, ...Object.entries(STATUS_LABEL).map(([k, l]) => ({ title: `${l}`, value: k }))]" v-model="status" class="mw-220 mt-0" />
    <v-text-field density="compact" hide-details type="date" v-model="date" class="mw-200 mt-0" />
    <v-btn variant="outlined" size="small" v-if="date" type="button" @click="date = ''">Nap törlése</v-btn>
  </div>

  <LoadingSpinner v-if="!rows" />
  <v-card tag="p" v-else-if="rows.content.length === 0" class="text-medium-emphasis pa-6">Nincs találat.</v-card>
  <v-card tag="section" v-else class="overflow-x-auto pa-6">
    <v-table density="comfortable" class="td-px2 th-px2">
      <thead><tr class="text-medium-emphasis"><th class="py-2">Időpont</th><th>Vállalkozás</th><th>Ügyfél</th><th>Szolgáltatás</th><th>Munkatárs</th><th>Státusz</th><th>Ár</th></tr></thead>
      <tbody>
        <tr v-for="a in rows.content" :key="a.id" class="border-t bc-soft">
          <td class="py-2">{{ stamp(a.starts_at) }}</td>
          <td>{{ a.business?.name }}</td>
          <td>{{ a.customer }}</td>
          <td>{{ a.service }}</td>
          <td>{{ a.staff }}</td>
          <td>{{ label(a.status) }}</td>
          <td>{{ huf(a.total_price_huf) }}</td>
        </tr>
      </tbody>
    </v-table>
    <Pagination v-if="rows.page.totalPages > 1" :page="page" :total-pages="rows.page.totalPages" :total-elements="rows.page.totalElements" label="foglalás" @change="go" />
  </v-card>
</template>
