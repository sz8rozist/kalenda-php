<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import type { AdminBusiness, Paged } from '@/types/admin'
import { onMounted, ref, watch } from 'vue'

const rows = ref<Paged<AdminBusiness> | null>(null)
const search = ref('')
const plan = ref('')
const page = ref(0)
let timer: ReturnType<typeof setTimeout> | undefined

async function load() {
  const q = new URLSearchParams({ page: String(page.value), size: '20' })
  if (search.value.trim()) q.set('search', search.value.trim())
  if (plan.value) q.set('plan', plan.value)
  rows.value = await api<Paged<AdminBusiness>>(`/admin/businesses?${q}`)
}
onMounted(load)
watch(plan, () => ((page.value = 0), load()))
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => ((page.value = 0), load()), 300)
})

async function toggle(b: AdminBusiness) {
  const next = !b.is_active
  if (!window.confirm(next ? `Visszakapcsolod a(z) „${b.name}" vállalkozást?` : `Felfüggeszted a(z) „${b.name}" vállalkozást? A foglalási oldala nem lesz elérhető.`)) return
  const res = await api<{ is_active: boolean }>(`/admin/businesses/${b.id}/toggle`, { method: 'POST' })
  b.is_active = res.is_active
}

const go = (p: number) => ((page.value = p), load())
const date = (iso: string | null) => (iso ? iso.slice(0, 10) : '')
</script>

<template>
  <PageHeader title="Vállalkozások" subtitle="Az összes regisztrált vállalkozás." />

  <div class="mb-4 d-flex flex-wrap ga-3">
    <v-text-field density="compact" hide-details v-model="search" placeholder="Keresés névre vagy e-mailre" class="mw-320 mt-0" />
    <v-select density="compact" hide-details :items="[{ title: 'Minden csomag', value: '' }, { title: 'Próba', value: 'trial' }, { title: 'Alap', value: 'basic' }, { title: 'Profi', value: 'professional' }]" v-model="plan" class="mw-200 mt-0" />
  </div>

  <LoadingSpinner v-if="!rows" />
  <v-card tag="p" v-else-if="rows.content.length === 0" class="text-medium-emphasis pa-6">Nincs találat.</v-card>
  <v-card tag="section" v-else class="overflow-x-auto pa-6">
    <v-table density="comfortable" class="td-px2 th-px2">
      <thead>
        <tr class="text-medium-emphasis"><th class="py-2">Vállalkozás</th><th>Tulajdonos</th><th>Csomag</th><th>Foglalás</th><th>Munkatárs</th><th>Szolg.</th><th>Regisztrált</th><th /></tr>
      </thead>
      <tbody>
        <tr v-for="b in rows.content" :key="b.id" class="border-t bc-soft">
          <td class="py-2">
            <RouterLink :to="`/business/${b.id}/dashboard`" class="font-weight-bold">{{ b.name }}</RouterLink>
            <span v-if="!b.is_active" class="ms-2 rounded-pill bg-danger-soft px-2 py-1 text-body-small font-weight-bold text-error">Felfüggesztve</span>
            <div class="text-body-small text-medium-emphasis">{{ b.city }} {{ b.email }}</div>
          </td>
          <td>{{ b.owner?.name }}<div class="text-body-small text-medium-emphasis">{{ b.owner?.email }}</div></td>
          <td>{{ b.plan }}</td>
          <td>{{ b.appointments_count }}</td>
          <td>{{ b.staff_count }}</td>
          <td>{{ b.services_count }}</td>
          <td>{{ date(b.created_at) }}</td>
          <td class="text-right">
            <v-btn variant="outlined" size="small" type="button" @click="toggle(b)" class="text-body-small">{{ b.is_active ? 'Felfüggeszt' : 'Visszakapcsol' }}</v-btn>
          </td>
        </tr>
      </tbody>
    </v-table>
    <Pagination v-if="rows.page.totalPages > 1" :page="page" :total-pages="rows.page.totalPages" :total-elements="rows.page.totalElements" label="vállalkozás" @change="go" />
  </v-card>
</template>
