<script setup lang="ts">
import Pagination from '@/components/Pagination.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api } from '@/lib/api'
import { dateOf } from '@/lib/dates'
import { SEGMENT_LABEL, type Campaign, type CampaignListing } from '@/types/customer'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/business/${businessId}`

const data = ref<CampaignListing | null>(null)
const pageNo = ref(0)
const error = ref('')

async function load() {
  data.value = await api<CampaignListing>(`/businesses/${businessId}/campaigns?page=${pageNo.value}`)
}
onMounted(load)

async function remove(c: Campaign) {
  if (!window.confirm(`Törlöd a piszkozatot: ${c.name}?`)) return
  error.value = ''
  try {
    await api(`/businesses/${businessId}/campaigns/${c.id}`, { method: 'DELETE' })
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}
</script>

<template>
  <PageHeader title="Kampányok" subtitle="E-mail ajánlatok azoknak az ügyfeleknek, akik hozzájárultak a marketing-levelekhez.">
    <template #actions><v-btn color="primary" :to="`${base}/campaigns/create`" prepend-icon="$plus">Új kampány</v-btn></template>
  </PageHeader>

  <FormMessage :text="error" />
  <LoadingSpinner v-if="!data" />
  <template v-else>
    <p class="mb-5 text-body-medium text-medium-emphasis">
      <b >{{ data.consent_count }}</b> ügyfél adott hozzájárulást · naponta legfeljebb {{ data.daily_limit }} kampány küldhető.
    </p>
    <v-card tag="p" v-if="data.campaigns.content.length === 0" class="text-medium-emphasis pa-6">Még nincs kampányod.</v-card>
    <ul v-else class="ma-0 d-grid list-none ga-3 pa-0">
      <v-card tag="li" v-for="c in data.campaigns.content" :key="c.id" class="d-flex flex-wrap align-center justify-space-between ga-3 pa-4">
        <div>
          <b>{{ c.name }}</b>
          <span class="ms-2 rounded-pill px-2 py-1 text-body-small font-weight-medium" :class="c.status === 'sent' ? 'bg-success-soft text-success' : 'bg-surface-variant text-medium-emphasis'">
            {{ c.status === 'sent' ? 'kiküldve' : c.status === 'draft' ? 'piszkozat' : 'küldés alatt' }}
          </span>
          <div class="text-body-medium text-medium-emphasis">
            {{ SEGMENT_LABEL[c.segment.type] }}<template v-if="c.status === 'sent'"> · {{ c.recipients_count }} címzett · {{ c.sent_at ? dateOf(c.sent_at) : '' }}</template>
          </div>
        </div>
        <div class="d-flex ga-4 text-body-medium font-weight-medium">
          <RouterLink :to="`${base}/campaigns/${c.id}`" class="text-primary text-decoration-none">{{ c.status === 'draft' ? 'Szerkesztés' : 'Megtekintés' }}</RouterLink>
          <v-btn variant="text" size="small" density="comfortable" color="error" v-if="c.status === 'draft'" type="button" @click="remove(c)">Törlés</v-btn>
        </div>
      </v-card>
    </ul>
    <Pagination v-if="data.campaigns.page.totalPages > 1" :page="pageNo" :total-pages="data.campaigns.page.totalPages" :total-elements="data.campaigns.page.totalElements" label="kampány" @change="pageNo = $event; load()" />
  </template>
</template>
