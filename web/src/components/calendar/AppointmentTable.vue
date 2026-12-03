<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import { api } from '@/lib/api'
import { formatHuf } from '@/types/offering'
import { STATUS_LABEL, type Appointment, type AppointmentStatus, type PageInfo } from '@/types/booking'
import { onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

const props = defineProps<{ businessId: string | number }>()
const router = useRouter()

const rows = ref<Appointment[]>([])
const page = ref<PageInfo>({ size: 20, number: 0, totalElements: 0, totalPages: 0 })
const status = ref<AppointmentStatus | ''>('')
const search = ref('')
const loading = ref(true)

async function load(pageNumber = 0) {
  loading.value = true
  const params = new URLSearchParams({ page: String(pageNumber), size: '20' })
  if (status.value) params.set('status', status.value)
  if (search.value.trim()) params.set('search', search.value.trim())
  const res = await api<{ appointments: { content: Appointment[]; page: PageInfo } }>(`/businesses/${props.businessId}/appointments?${params}`)
  rows.value = res.appointments.content
  page.value = res.appointments.page
  loading.value = false
}

onMounted(() => load())
watch(status, () => load())
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => load(), 300)
})

const fmt = (iso: string) => `${iso.slice(0, 10)} ${iso.slice(11, 16)}`
</script>

<template>
  <div class="mb-4 d-flex flex-wrap ga-3">
    <v-text-field density="compact" hide-details type="search" label="Keresés" v-model="search" placeholder="Keresés: név, e-mail, telefon" aria-label="Keresés" class="w-64 mt-0" />
    <v-select density="compact" hide-details label="Státusz szűrő" :items="[{ title: 'Minden státusz', value: '' }, ...Object.entries(STATUS_LABEL).map(([key, label]) => ({ title: `${label}`, value: key }))]" v-model="status" aria-label="Státusz szűrő" class="w-48 mt-0" />
  </div>

  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="rows.length === 0" class="text-medium-emphasis pa-6">Nincs a szűrésnek megfelelő foglalás.</v-card>
  <v-card v-else class="overflow-x-auto pa-0">
    <v-table density="comfortable">
      <thead>
        <tr class="border-b bc-soft text-medium-emphasis">
          <th class="px-4 py-3 font-weight-medium">Időpont</th>
          <th class="px-4 py-3 font-weight-medium">Ügyfél</th>
          <th class="px-4 py-3 font-weight-medium">Szolgáltatás</th>
          <th class="px-4 py-3 font-weight-medium">Munkatárs</th>
          <th class="px-4 py-3 font-weight-medium">Ár</th>
          <th class="px-4 py-3 font-weight-medium">Státusz</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="a in rows" :key="a.id" class="cursor-pointer border-b bc-soft last-nb" @click="router.push(`/business/${businessId}/appointments/${a.id}`)">
          <td class="text-no-wrap px-4 py-3 font-weight-medium">{{ fmt(a.starts_at) }}</td>
          <td class="px-4 py-3">{{ a.customer?.name ?? '–' }}</td>
          <td class="px-4 py-3">
            <span v-if="a.service" class="me-2 d-inline-block sz-10 rounded-pill" :style="{ background: a.service.color }" />{{ a.service?.name }}
          </td>
          <td class="px-4 py-3">{{ a.staff?.name }}</td>
          <td class="px-4 py-3">{{ formatHuf(a.total_price_huf) }}</td>
          <td class="px-4 py-3">{{ STATUS_LABEL[a.status] }}</td>
        </tr>
      </tbody>
    </v-table>
  </v-card>

  <Pagination v-if="page.totalPages > 1" :page="page.number" :total-pages="page.totalPages" :total-elements="page.totalElements" label="foglalás" @change="load" />
</template>
