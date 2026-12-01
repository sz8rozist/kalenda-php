<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import { usePaged } from '@/composables/usePaged'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { formatHuf, type Service } from '@/types/offering'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const base = `/business/${route.params.businessId}`
const services = ref<Service[]>([])
const loading = ref(true)
const message = ref('')

async function load() {
  services.value = await api<Service[]>(`/businesses/${route.params.businessId}/services`)
  loading.value = false
}
onMounted(load)

async function toggleActive(service: Service) {
  const updated = await api<Service>(`/businesses/${route.params.businessId}/services/${service.id}`, { method: 'PATCH', json: { is_active: !service.is_active } })
  Object.assign(service, updated)
}

async function remove(service: Service) {
  if (!window.confirm(`Biztosan törlöd: ${service.name}?`)) return
  const result = await api<{ deleted: boolean; message: string }>(`/businesses/${route.params.businessId}/services/${service.id}`, { method: 'DELETE' })
  message.value = result.message
  await load()
}

// Kliensoldali lapozás (a szerver az egész listát adja)
const { page: svcPage, items: svcItems, total: svcTotal, totalPages: svcPages } = usePaged(services, 15)
</script>

<template>
  <PageHeader title="Szolgáltatások" subtitle="Amit az ügyfelek lefoglalhatnak.">
    <template #actions>
      <RouterLink :to="`${base}/services/addons`" class="btn-ghost no-underline">Kiegészítők</RouterLink>
      <RouterLink :to="`${base}/services/create`" class="btn-primary no-underline"><Plus :size="18" /> Új szolgáltatás</RouterLink>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />

  <LoadingSpinner v-if="loading" />
  <p v-else-if="services.length === 0" class="card text-muted">Még nincs szolgáltatásod. Vegyél fel egyet, hogy foglalni lehessen.</p>
  <div v-else class="card overflow-x-auto !p-0">
    <table class="w-full border-collapse text-left text-sm">
      <thead>
        <tr class="border-b border-line-soft text-muted">
          <th class="px-4 py-3 font-semibold">Szolgáltatás</th>
          <th class="px-4 py-3 font-semibold">Időtartam</th>
          <th class="px-4 py-3 font-semibold">Ár</th>
          <th class="px-4 py-3 font-semibold">Foglalás</th>
          <th class="px-4 py-3 font-semibold">Aktív</th>
          <th class="px-4 py-3" />
        </tr>
      </thead>
      <tbody>
        <tr v-for="s in svcItems" :key="s.id" class="border-b border-line-soft last:border-0" :class="{ 'opacity-60': !s.is_active }">
          <td class="px-4 py-3">
            <span class="mr-2 inline-block size-3 rounded-full align-middle" :style="{ background: s.color }" />
            <b>{{ s.name }}</b>
            <span v-if="s.is_group" class="ml-2 rounded-full bg-brand-soft px-2 py-0.5 text-xs font-semibold text-brand">csoportos</span>
            <span v-if="s.is_rental" class="ml-2 rounded-full bg-brand-soft px-2 py-0.5 text-xs font-semibold text-brand">bérlés</span>
          </td>
          <td class="px-4 py-3">{{ s.duration_minutes }} perc</td>
          <td class="px-4 py-3">{{ formatHuf(s.price_huf) }}</td>
          <td class="px-4 py-3">{{ s.appointments_count ?? 0 }}</td>
          <td class="px-4 py-3">
            <input type="checkbox" class="size-[18px] accent-brand" :checked="s.is_active" :aria-label="`${s.name} aktív`" @change="toggleActive(s)" />
          </td>
          <td class="whitespace-nowrap px-4 py-3 text-right">
            <RouterLink :to="`${base}/services/${s.id}/edit`" class="mr-2 inline-flex items-center gap-1 font-semibold text-brand no-underline"><Pencil :size="16" /> Szerkesztés</RouterLink>
            <button type="button" class="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent font-semibold text-danger" @click="remove(s)"><Trash2 :size="16" /> Törlés</button>
          </td>
        </tr>
      </tbody>
    </table>
    <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="szolgáltatás" @change="svcPage = $event" />
  </div>
</template>
