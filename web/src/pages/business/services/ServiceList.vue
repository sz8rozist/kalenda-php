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
      <v-btn variant="outlined" :to="`${base}/services/addons`">Kiegészítők</v-btn>
      <v-btn color="primary" :to="`${base}/services/create`"><Plus :size="18" /> Új szolgáltatás</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />

  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="services.length === 0" class="text-medium-emphasis pa-6">Még nincs szolgáltatásod. Vegyél fel egyet, hogy foglalni lehessen.</v-card>
  <v-card v-else class="overflow-x-auto pa-0">
    <v-table density="comfortable">
      <thead>
        <tr class="border-b bc-soft text-medium-emphasis">
          <th class="px-4 py-3 font-weight-medium">Szolgáltatás</th>
          <th class="px-4 py-3 font-weight-medium">Időtartam</th>
          <th class="px-4 py-3 font-weight-medium">Ár</th>
          <th class="px-4 py-3 font-weight-medium">Foglalás</th>
          <th class="px-4 py-3 font-weight-medium">Aktív</th>
          <th class="px-4 py-3" />
        </tr>
      </thead>
      <tbody>
        <tr v-for="s in svcItems" :key="s.id" class="border-b bc-soft last-nb" :class="{ 'op-60': !s.is_active }">
          <td class="px-4 py-3">
            <span class="me-2 d-inline-block sz-12 rounded-pill align-middle" :style="{ background: s.color }" />
            <b>{{ s.name }}</b>
            <span v-if="s.is_group" class="ms-2 rounded-pill bg-brand-soft px-2 py-1 text-body-small font-weight-medium text-primary">csoportos</span>
            <span v-if="s.is_rental" class="ms-2 rounded-pill bg-brand-soft px-2 py-1 text-body-small font-weight-medium text-primary">bérlés</span>
          </td>
          <td class="px-4 py-3">{{ s.duration_minutes }} perc</td>
          <td class="px-4 py-3">{{ formatHuf(s.price_huf) }}</td>
          <td class="px-4 py-3">{{ s.appointments_count ?? 0 }}</td>
          <td class="px-4 py-3">
            <v-switch :model-value="!!s.is_active" density="compact" :aria-label="`${s.name} aktív`" @update:model-value="toggleActive(s)" />
          </td>
          <td class="text-no-wrap px-4 py-3 text-right">
            <RouterLink :to="`${base}/services/${s.id}/edit`" class="me-2 d-inline-flex align-center ga-1 font-weight-medium text-primary text-decoration-none"><Pencil :size="16" /> Szerkesztés</RouterLink>
            <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(s)" class="d-inline-flex align-center ga-1"><Trash2 :size="16" /> Törlés</v-btn>
          </td>
        </tr>
      </tbody>
    </v-table>
    <Pagination :page="svcPage" :total-pages="svcPages" :total-elements="svcTotal" label="szolgáltatás" @change="svcPage = $event" />
  </v-card>
</template>
