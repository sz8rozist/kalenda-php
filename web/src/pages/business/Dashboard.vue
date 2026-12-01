<script setup lang="ts">
import { api } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { useBusinessStore } from '@/stores/business'
import type { Dashboard } from '@/types/business'
import { CalendarCheck, CalendarDays, ListChecks, UsersRound } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

const auth = useAuthStore()
const business = useBusinessStore()
const data = ref<Dashboard | null>(null)
const failed = ref(false)

onMounted(async () => {
  try {
    data.value = await api<Dashboard>(`/businesses/${business.current!.id}/dashboard`)
  } catch {
    failed.value = true
  }
})

const firstName = computed(() => auth.user?.name.split(' ').slice(-1)[0] ?? '')

const stats = computed(() => {
  const c = data.value?.counts
  if (!c) return []
  const items = [
    { label: 'Mai foglalások', value: c.appointments_today, icon: CalendarDays },
    { label: 'Megerősített foglalások', value: c.confirmed_appointments, icon: CalendarCheck },
    { label: 'Összes foglalás', value: c.appointments, icon: ListChecks },
    { label: 'Szolgáltatások', value: c.services, icon: ListChecks },
  ]
  if (!data.value?.is_solo) items.push({ label: 'Munkatársak', value: c.staff, icon: UsersRound })
  return items
})
</script>

<template>
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Szia, {{ firstName }}!</h1>
  <p class="mb-6 mt-1 text-medium-emphasis">{{ business.current?.name }} – a mai nap áttekintése.</p>

  <p v-if="failed" class="rounded-lg bg-danger-soft px-4 py-3 text-body-medium font-weight-medium text-error" role="alert">Az irányítópult adatai nem tölthetők be.</p>

  <section v-if="data" aria-label="Összesítő" class="mb-6 d-grid ga-4 cols-auto-200">
    <v-card v-for="s in stats" :key="s.label" class="pa-5">
      <div class="d-flex align-center ga-2 text-body-medium font-weight-medium text-medium-emphasis"><component :is="s.icon" :size="18" /> {{ s.label }}</div>
      <div class="mt-2 font-display fs-34 font-weight-bold">{{ s.value }}</div>
    </v-card>
  </section>

  <v-card tag="section" v-if="data" class="pa-6">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Mai foglalások</h2>
    <p v-if="data.today.length === 0" class="ma-0 text-medium-emphasis">Ma még nincs foglalás. A naptár és a foglalások hamarosan itt is megjelennek.</p>
  </v-card>
</template>
