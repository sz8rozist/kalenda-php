<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import type { AdminDashboard } from '@/types/admin'
import { computed, onMounted, ref } from 'vue'

const data = ref<AdminDashboard | null>(null)
onMounted(async () => (data.value = await api<AdminDashboard>('/admin/dashboard')))

const tiles = computed(() =>
  data.value
    ? [
        { label: 'Felhasználók', value: data.value.total_users },
        { label: 'Vállalkozások', value: data.value.total_businesses },
        { label: 'Foglalások összesen', value: data.value.total_appointments },
        { label: 'Fizető előfizetők', value: data.value.active_subscriptions },
        { label: 'Mai foglalások', value: data.value.appointments_today },
        { label: 'Ebben a hónapban felvett', value: data.value.appointments_this_month },
      ]
    : [],
)
const plans = computed(() =>
  data.value
    ? [
        { label: 'Próba', value: data.value.free_plan },
        { label: 'Alap', value: data.value.basic_plan },
        { label: 'Profi', value: data.value.professional_plan },
      ]
    : [],
)
</script>

<template>
  <PageHeader title="Platform áttekintés" subtitle="A teljes Kalenda-platform számai." />
  <LoadingSpinner v-if="!data" />
  <template v-else>
    <div class="mb-6 grid max-w-[900px] gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="t in tiles" :key="t.label" class="card !p-4">
        <div class="text-sm text-muted">{{ t.label }}</div>
        <div class="font-display text-3xl font-extrabold">{{ t.value }}</div>
      </div>
    </div>
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Előfizetések csomagonként</h2>
    <div class="grid max-w-[900px] gap-3 sm:grid-cols-3">
      <div v-for="p in plans" :key="p.label" class="card !p-4">
        <div class="text-sm text-muted">{{ p.label }}</div>
        <div class="font-display text-2xl font-extrabold">{{ p.value }}</div>
      </div>
    </div>
  </template>
</template>
