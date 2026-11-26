<script setup lang="ts">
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
  <div class="mb-4 flex flex-wrap gap-3">
    <input v-model="search" class="input !w-64" type="search" placeholder="Keresés: név, e-mail, telefon" aria-label="Keresés" />
    <select v-model="status" class="input !w-48" aria-label="Státusz szűrő">
      <option value="">Minden státusz</option>
      <option v-for="(label, key) in STATUS_LABEL" :key="key" :value="key">{{ label }}</option>
    </select>
  </div>

  <LoadingSpinner v-if="loading" />
  <p v-else-if="rows.length === 0" class="card text-muted">Nincs a szűrésnek megfelelő foglalás.</p>
  <div v-else class="card overflow-x-auto !p-0">
    <table class="w-full border-collapse text-left text-sm">
      <thead>
        <tr class="border-b border-line-soft text-muted">
          <th class="px-4 py-3 font-semibold">Időpont</th>
          <th class="px-4 py-3 font-semibold">Ügyfél</th>
          <th class="px-4 py-3 font-semibold">Szolgáltatás</th>
          <th class="px-4 py-3 font-semibold">Munkatárs</th>
          <th class="px-4 py-3 font-semibold">Ár</th>
          <th class="px-4 py-3 font-semibold">Státusz</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="a in rows" :key="a.id" class="cursor-pointer border-b border-line-soft last:border-0 hover:bg-surface-2" @click="router.push(`/business/${businessId}/appointments/${a.id}`)">
          <td class="whitespace-nowrap px-4 py-3 font-semibold">{{ fmt(a.starts_at) }}</td>
          <td class="px-4 py-3">{{ a.customer?.name ?? '–' }}</td>
          <td class="px-4 py-3">
            <span v-if="a.service" class="mr-2 inline-block size-2.5 rounded-full" :style="{ background: a.service.color }" />{{ a.service?.name }}
          </td>
          <td class="px-4 py-3">{{ a.staff?.name }}</td>
          <td class="px-4 py-3">{{ formatHuf(a.total_price_huf) }}</td>
          <td class="px-4 py-3">{{ STATUS_LABEL[a.status] }}</td>
        </tr>
      </tbody>
    </table>
  </div>

  <div v-if="page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
    <button type="button" class="btn-ghost !h-9 !px-4" :disabled="page.number === 0" @click="load(page.number - 1)">← Előző</button>
    <span class="text-muted">{{ page.number + 1 }} / {{ page.totalPages }} · {{ page.totalElements }} foglalás</span>
    <button type="button" class="btn-ghost !h-9 !px-4" :disabled="page.number + 1 >= page.totalPages" @click="load(page.number + 1)">Következő →</button>
  </div>
</template>
