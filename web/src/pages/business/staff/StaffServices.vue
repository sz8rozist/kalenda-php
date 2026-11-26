<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { Service, Staff } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const staffId = route.params.staffId

const staff = ref<Staff | null>(null)
const services = ref<Service[]>([])
const selected = ref<number[]>([])
const loading = ref(true)
const saved = ref(false)
const form = useForm({})

onMounted(async () => {
  ;[staff.value, services.value] = await Promise.all([api<Staff>(`/businesses/${businessId}/staff/${staffId}`), api<Service[]>(`/businesses/${businessId}/services`)])
  selected.value = [...staff.value.service_ids]
  loading.value = false
})

async function save() {
  saved.value = false
  const ok = await form.submit(async () => {
    staff.value = await api<Staff>(`/businesses/${businessId}/staff/${staffId}/services`, { method: 'PUT', json: { service_ids: selected.value } })
  })
  saved.value = ok
}
</script>

<template>
  <PageHeader :title="`Szolgáltatások – ${staff?.name ?? ''}`" subtitle="Foglalni csak olyan szolgáltatásra lehet, amit a munkatárs végez.">
    <template #actions><RouterLink :to="`/business/${businessId}/staff`" class="btn-ghost no-underline">← Munkatársak</RouterLink></template>
  </PageHeader>

  <form class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A szolgáltatások mentve." />
    <FormMessage :text="form.message.value || form.error('service_ids.0')" />

    <LoadingSpinner v-if="loading" />
    <template v-else>
      <p v-if="services.length === 0" class="text-muted">Még nincs szolgáltatás – előbb vegyél fel egyet.</p>
      <label v-for="s in services" :key="s.id" class="mb-2 flex items-center gap-2.5">
        <input v-model="selected" type="checkbox" :value="s.id" class="size-[18px] accent-brand" />
        <span class="inline-block size-3 rounded-full" :style="{ background: s.color }" /> {{ s.name }}
        <span class="text-sm text-muted">· {{ s.duration_minutes }} perc</span>
      </label>
      <button type="submit" class="btn-primary mt-4" :disabled="form.busy.value">Mentés</button>
    </template>
  </form>
</template>
