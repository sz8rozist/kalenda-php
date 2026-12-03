<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import type { Service, Staff } from '@/types/offering'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/business/${businessId}`
const all = ref<Staff[]>([])
const services = ref<Service[]>([])
const loading = ref(true)
const message = ref('')
const error = ref('')

const resources = computed(() => all.value.filter((s) => s.kind === 'resource'))
const rentalNames = (r: Staff) => services.value.filter((s) => s.is_rental && r.service_ids.includes(s.id)).map((s) => s.name)

async function load() {
  ;[all.value, services.value] = await Promise.all([api<Staff[]>(`/businesses/${businessId}/staff`), api<Service[]>(`/businesses/${businessId}/services`)])
  loading.value = false
}
onMounted(load)

async function remove(r: Staff) {
  if (!window.confirm(`Biztosan törlöd: ${r.name}?${r.appointments_count ? ` ${r.appointments_count} foglalása is törlődik.` : ''}`)) return
  message.value = ''
  error.value = ''
  try {
    await api(`/businesses/${businessId}/staff/${r.id}`, { method: 'DELETE' })
    message.value = 'Törölve.'
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}
</script>

<template>
  <PageHeader title="Pályák és termek" subtitle="Bérelhető helyszínek – a bérlés szolgáltatásokat (óradíjjal) rendeld hozzájuk.">
    <template #actions>
      <v-btn variant="outlined" :to="`${base}/services/create`" prepend-icon="$plus">Új bérlés-szolgáltatás</v-btn>
      <v-btn color="primary" :to="`${base}/resources/create`" prepend-icon="$plus">Új pálya / terem</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="loading" />
  <v-card tag="p" v-else-if="resources.length === 0" class="text-medium-emphasis pa-6">Még nincs pálya vagy terem. Vegyél fel egyet, majd rendelj hozzá bérlés-szolgáltatást.</v-card>
  <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
    <v-card tag="li" v-for="r in resources" :key="r.id" :class="{ 'op-60': !r.is_active }" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
      <div class="d-flex align-center ga-3">
        <span class="sz-40 rounded-lg" :style="{ background: r.color }" aria-hidden="true" />
        <div>
          <b>{{ r.name }}</b>
          <span v-if="!r.is_active" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">inaktív</span>
          <div class="text-body-medium text-medium-emphasis">{{ rentalNames(r).join(', ') || 'Nincs hozzárendelt bérlés-szolgáltatás' }}</div>
        </div>
      </div>
      <div class="d-flex ga-4 text-body-medium font-weight-medium">
        <RouterLink :to="`${base}/resources/${r.id}/edit`" class="text-primary text-decoration-none">Szerkesztés</RouterLink>
        <RouterLink :to="`${base}/staff/${r.id}/hours`" class="text-primary text-decoration-none">Nyitvatartás</RouterLink>
        <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(r)">Törlés</v-btn>
      </div>
    </v-card>
  </ul>
</template>
