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
      <v-btn color="primary" :to="`${base}/staff/create`" prepend-icon="$plus">Új munkatárs</v-btn>
    </template>
  </PageHeader>

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="loading" />
  <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
    <v-card tag="li" v-for="s in staff" :key="s.id" :class="{ 'op-60': !s.is_active }" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
      <div class="d-flex align-center ga-3">
        <span class="sz-40 rounded-pill" :style="{ background: s.color }" aria-hidden="true" />
        <div>
          <b>{{ s.name }}</b>
          <span v-if="s.has_account" class="ms-2 rounded-pill bg-success-soft px-2 py-1 text-body-small font-weight-medium text-success">van fiókja</span>
          <span v-if="!s.is_active" class="ms-2 rounded-pill bg-surface-variant px-2 py-1 text-body-small font-weight-medium text-medium-emphasis">inaktív</span>
          <div class="text-body-medium text-medium-emphasis">{{ s.email ?? 'nincs e-mail' }} · {{ s.service_ids.length }} szolgáltatás</div>
        </div>
      </div>
      <div class="d-flex flex-wrap gc-4 gr-1 text-body-medium font-weight-medium">
        <RouterLink :to="`${base}/staff/${s.id}/edit`" class="text-primary text-decoration-none">Szerkesztés</RouterLink>
        <RouterLink :to="`${base}/staff/${s.id}/hours`" class="text-primary text-decoration-none">Munkaidő</RouterLink>
        <RouterLink :to="`${base}/staff/${s.id}/services`" class="text-primary text-decoration-none">Szolgáltatások</RouterLink>
        <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="!s.has_account && s.email" type="button" @click="invite(s)">Meghívás</v-btn>
        <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="s.has_account" type="button" @click="revoke(s)" class="text-warning">Hozzáférés megvonása</v-btn>
        <v-btn variant="text" size="small" density="comfortable" color="error" type="button" @click="remove(s)">Törlés</v-btn>
      </div>
    </v-card>
  </ul>
</template>
