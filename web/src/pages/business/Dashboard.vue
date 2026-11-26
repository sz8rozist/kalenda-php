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
  <h1 class="m-0 font-display text-[28px] font-extrabold">Szia, {{ firstName }}!</h1>
  <p class="mb-6 mt-1 text-muted">{{ business.current?.name }} – a mai nap áttekintése.</p>

  <p v-if="failed" class="rounded-xl bg-danger-soft px-4 py-3 text-sm font-semibold text-danger" role="alert">Az irányítópult adatai nem tölthetők be.</p>

  <section v-if="data" aria-label="Összesítő" class="mb-6 grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))]">
    <div v-for="s in stats" :key="s.label" class="card !p-5">
      <div class="flex items-center gap-2 text-sm font-semibold text-muted"><component :is="s.icon" :size="18" /> {{ s.label }}</div>
      <div class="mt-2 font-display text-[34px] font-extrabold leading-none">{{ s.value }}</div>
    </div>
  </section>

  <section v-if="data" class="card">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Mai foglalások</h2>
    <p v-if="data.today.length === 0" class="m-0 text-muted">Ma még nincs foglalás. A naptár és a foglalások hamarosan itt is megjelennek.</p>
  </section>
</template>
