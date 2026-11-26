<script setup lang="ts">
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

  <div class="mb-4 flex flex-wrap gap-3">
    <input v-model="search" class="input max-w-[320px]" placeholder="Keresés névre vagy e-mailre" />
    <select v-model="plan" class="input max-w-[200px]">
      <option value="">Minden csomag</option>
      <option value="trial">Próba</option>
      <option value="basic">Alap</option>
      <option value="professional">Profi</option>
    </select>
  </div>

  <LoadingSpinner v-if="!rows" />
  <p v-else-if="rows.content.length === 0" class="card text-muted">Nincs találat.</p>
  <section v-else class="card overflow-x-auto">
    <table class="w-full border-collapse text-left text-sm [&_td]:px-2 [&_th]:px-2">
      <thead>
        <tr class="text-muted"><th class="py-2">Vállalkozás</th><th>Tulajdonos</th><th>Csomag</th><th>Foglalás</th><th>Munkatárs</th><th>Szolg.</th><th>Regisztrált</th><th /></tr>
      </thead>
      <tbody>
        <tr v-for="b in rows.content" :key="b.id" class="border-t border-line-soft">
          <td class="py-2">
            <RouterLink :to="`/business/${b.id}/dashboard`" class="font-bold">{{ b.name }}</RouterLink>
            <span v-if="!b.is_active" class="ml-2 rounded-full bg-danger-soft px-2 py-0.5 text-xs font-bold text-danger">Felfüggesztve</span>
            <div class="text-xs text-muted">{{ b.city }} {{ b.email }}</div>
          </td>
          <td>{{ b.owner?.name }}<div class="text-xs text-muted">{{ b.owner?.email }}</div></td>
          <td>{{ b.plan }}</td>
          <td>{{ b.appointments_count }}</td>
          <td>{{ b.staff_count }}</td>
          <td>{{ b.services_count }}</td>
          <td>{{ date(b.created_at) }}</td>
          <td class="text-right">
            <button type="button" class="btn-ghost !h-8 !px-3 !text-xs" @click="toggle(b)">{{ b.is_active ? 'Felfüggeszt' : 'Visszakapcsol' }}</button>
          </td>
        </tr>
      </tbody>
    </table>
    <div v-if="rows.page.totalPages > 1" class="mt-4 flex items-center justify-between text-sm">
      <button type="button" class="btn-ghost !h-9" :disabled="page === 0" @click="go(page - 1)">← Előző</button>
      <span class="text-muted">{{ page + 1 }} / {{ rows.page.totalPages }} · {{ rows.page.totalElements }} vállalkozás</span>
      <button type="button" class="btn-ghost !h-9" :disabled="page + 1 >= rows.page.totalPages" @click="go(page + 1)">Következő →</button>
    </div>
  </section>
</template>
