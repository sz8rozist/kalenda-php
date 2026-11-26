<script setup lang="ts">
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
    <template #actions><RouterLink :to="`${base}/campaigns/create`" class="btn-primary no-underline">Új kampány</RouterLink></template>
  </PageHeader>

  <FormMessage :text="error" />
  <LoadingSpinner v-if="!data" />
  <template v-else>
    <p class="mb-5 text-sm text-muted">
      <b class="text-ink">{{ data.consent_count }}</b> ügyfél adott hozzájárulást · naponta legfeljebb {{ data.daily_limit }} kampány küldhető.
    </p>
    <p v-if="data.campaigns.content.length === 0" class="card text-muted">Még nincs kampányod.</p>
    <ul v-else class="m-0 grid list-none gap-3 p-0">
      <li v-for="c in data.campaigns.content" :key="c.id" class="card flex flex-wrap items-center justify-between gap-3 !p-4">
        <div>
          <b>{{ c.name }}</b>
          <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold" :class="c.status === 'sent' ? 'bg-ok-soft text-ok' : 'bg-surface-2 text-muted'">
            {{ c.status === 'sent' ? 'kiküldve' : c.status === 'draft' ? 'piszkozat' : 'küldés alatt' }}
          </span>
          <div class="text-sm text-muted">
            {{ SEGMENT_LABEL[c.segment.type] }}<template v-if="c.status === 'sent'"> · {{ c.recipients_count }} címzett · {{ c.sent_at ? dateOf(c.sent_at) : '' }}</template>
          </div>
        </div>
        <div class="flex gap-4 text-sm font-semibold">
          <RouterLink :to="`${base}/campaigns/${c.id}`" class="text-brand no-underline">{{ c.status === 'draft' ? 'Szerkesztés' : 'Megtekintés' }}</RouterLink>
          <button v-if="c.status === 'draft'" type="button" class="cursor-pointer border-0 bg-transparent font-semibold text-danger" @click="remove(c)">Törlés</button>
        </div>
      </li>
    </ul>
    <div v-if="data.campaigns.page.totalPages > 1" class="mt-4 flex items-center gap-3 text-sm">
      <button type="button" class="btn-ghost" :disabled="pageNo === 0" @click="pageNo--; load()">← Előző</button>
      <span class="text-muted">{{ data.campaigns.page.number + 1 }} / {{ data.campaigns.page.totalPages }}</span>
      <button type="button" class="btn-ghost" :disabled="pageNo + 1 >= data.campaigns.page.totalPages" @click="pageNo++; load()">Következő →</button>
    </div>
  </template>
</template>
