<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import type { Staff } from '@/types/offering'
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/business/${businessId}`
const all = ref<Staff[]>([])
const loading = ref(true)
const message = ref('')
const error = ref('')

// A pályák / termek (kind = resource) a "Pályák és termek" oldalon vannak.
const staff = computed(() => all.value.filter((s) => s.kind === 'person'))

async function load() {
  all.value = await api<Staff[]>(`/businesses/${businessId}/staff`)
  loading.value = false
}
onMounted(load)

async function run(action: () => Promise<string | void>) {
  message.value = ''
  error.value = ''
  try {
    const text = await action()
    if (text) message.value = text
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}

const invite = (s: Staff) =>
  run(async () => {
    await api(`/businesses/${businessId}/staff/${s.id}/invite`, { method: 'POST' })
    return `Meghívót küldtünk ide: ${s.email}`
  })

const revoke = (s: Staff) =>
  window.confirm(`${s.name} többé nem tud belépni. A profilja és a foglalásai megmaradnak. Folytatod?`)
    ? run(async () => {
        await api(`/businesses/${businessId}/staff/${s.id}/access`, { method: 'DELETE' })
        return 'A bejelentkezés megszűnt.'
      })
    : undefined

const remove = (s: Staff) =>
  window.confirm(
    `Biztosan törlöd: ${s.name}?${s.appointments_count ? ` ${s.appointments_count} foglalása is törlődik` + (s.upcoming_appointments_count ? ` (ebből ${s.upcoming_appointments_count} jövőbeli)` : '') + '.' : ''}`,
  )
    ? run(async () => {
        const r = await api<{ deleted_appointments: number }>(`/businesses/${businessId}/staff/${s.id}`, { method: 'DELETE' })
        return `Munkatárs törölve (${r.deleted_appointments} foglalással).`
      })
    : undefined
</script>

<template>
  <PageHeader title="Munkatársak" subtitle="Saját munkaidővel, szolgáltatásokkal és – ha szeretnéd – bejelentkezési fiókkal.">
    <template #actions>
      <RouterLink :to="`${base}/staff/create`" class="btn-primary no-underline">Új munkatárs</RouterLink>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="loading" />
  <ul v-else class="m-0 grid list-none gap-3 p-0">
    <li v-for="s in staff" :key="s.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4" :class="{ 'opacity-60': !s.is_active }">
      <div class="flex items-center gap-3">
        <span class="size-10 rounded-full" :style="{ background: s.color }" aria-hidden="true" />
        <div>
          <b>{{ s.name }}</b>
          <span v-if="s.has_account" class="ml-2 rounded-full bg-ok-soft px-2 py-0.5 text-xs font-semibold text-ok">van fiókja</span>
          <span v-if="!s.is_active" class="ml-2 rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold text-muted">inaktív</span>
          <div class="text-sm text-muted">{{ s.email ?? 'nincs e-mail' }} · {{ s.service_ids.length }} szolgáltatás</div>
        </div>
      </div>
      <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm font-semibold">
        <RouterLink :to="`${base}/staff/${s.id}/edit`" class="text-brand no-underline">Szerkesztés</RouterLink>
        <RouterLink :to="`${base}/staff/${s.id}/hours`" class="text-brand no-underline">Munkaidő</RouterLink>
        <RouterLink :to="`${base}/staff/${s.id}/services`" class="text-brand no-underline">Szolgáltatások</RouterLink>
        <button v-if="!s.has_account && s.email" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-brand" @click="invite(s)">Meghívás</button>
        <button v-if="s.has_account" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-warn" @click="revoke(s)">Hozzáférés megvonása</button>
        <button type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(s)">Törlés</button>
      </div>
    </li>
  </ul>
</template>
