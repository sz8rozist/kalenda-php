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
    <template #actions><v-btn variant="outlined" :to="`/business/${businessId}/staff`">← Munkatársak</v-btn></template>
  </PageHeader>

  <v-card tag="form" novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage v-if="saved" tone="ok" text="A szolgáltatások mentve." />
    <FormMessage :text="form.message.value || form.error('service_ids.0')" />

    <LoadingSpinner v-if="loading" />
    <template v-else>
      <p v-if="services.length === 0" class="text-medium-emphasis">Még nincs szolgáltatás – előbb vegyél fel egyet.</p>
      <v-checkbox v-model="selected" :value="s.id" v-for="s in services" :key="s.id" class="mb-2"><template #label><span class="d-inline-block sz-12 rounded-pill" :style="{ background: s.color }" /> {{ s.name }} <span class="text-body-medium text-medium-emphasis">· {{ s.duration_minutes }} perc</span></template></v-checkbox>
      <v-btn color="primary" type="submit" :disabled="form.busy.value" class="mt-4">Mentés</v-btn>
    </template>
  </v-card>
</template>
