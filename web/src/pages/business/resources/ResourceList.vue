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
      <RouterLink :to="`${base}/services/create`" class="btn-ghost no-underline">Új bérlés-szolgáltatás</RouterLink>
      <RouterLink :to="`${base}/resources/create`" class="btn-primary no-underline">Új pálya / terem</RouterLink>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="loading" />
  <p v-else-if="resources.length === 0" class="card text-muted">Még nincs pálya vagy terem. Vegyél fel egyet, majd rendelj hozzá bérlés-szolgáltatást.</p>
  <ul v-else class="m-0 grid list-none gap-3 p-0">
    <li v-for="r in resources" :key="r.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4" :class="{ 'opacity-60': !r.is_active }">
      <div class="flex items-center gap-3">
        <span class="size-10 rounded-xl" :style="{ background: r.color }" aria-hidden="true" />
        <div>
          <b>{{ r.name }}</b>
          <span v-if="!r.is_active" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">inaktív</span>
          <div class="text-sm text-muted">{{ rentalNames(r).join(', ') || 'Nincs hozzárendelt bérlés-szolgáltatás' }}</div>
        </div>
      </div>
      <div class="flex gap-4 text-sm font-semibold">
        <RouterLink :to="`${base}/resources/${r.id}/edit`" class="text-brand no-underline">Szerkesztés</RouterLink>
        <RouterLink :to="`${base}/staff/${r.id}/hours`" class="text-brand no-underline">Nyitvatartás</RouterLink>
        <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(r)">Törlés</button>
      </div>
    </li>
  </ul>
</template>
