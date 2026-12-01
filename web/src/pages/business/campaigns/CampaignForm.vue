<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import type { Service } from '@/types/offering'
import { SEGMENT_LABEL, type Campaign, type CampaignSegment, type SegmentType } from '@/types/customer'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId
const campaignId = route.params.campaignId as string | undefined
const editing = campaignId !== undefined
const path = `/businesses/${businessId}/campaigns`

const form = useForm({ name: '', subject: '', body: '', type: 'all' as SegmentType, days: 90, service_id: null as number | null })
const services = ref<Service[]>([])
const status = ref('draft')
const loading = ref(true)
const count = ref<number | null>(null)
const message = ref('')

const readonly = computed(() => status.value !== 'draft')
const segment = computed<CampaignSegment>(() => {
  const v = form.values
  const s: CampaignSegment = { type: v.type }
  if (v.type === 'inactive' || v.type === 'new') s.days = v.days
  if (v.type === 'service' && v.service_id) s.service_id = v.service_id
  return s
})

onMounted(async () => {
  services.value = await api<Service[]>(`/businesses/${businessId}/services`)
  if (editing) {
    const c = await api<Campaign>(`${path}/${campaignId}`).catch(() => null)
    if (c) apply(c)
  }
  loading.value = false
  refreshCount()
})

function apply(c: Campaign) {
  status.value = c.status
  Object.assign(form.values, { name: c.name, subject: c.subject, body: c.body, type: c.segment.type, days: c.segment.days ?? 90, service_id: c.segment.service_id ?? null })
}

// Élő címzett-szám a szegmens változásakor.
let timer: ReturnType<typeof setTimeout> | undefined
async function refreshCount() {
  count.value = null
  if (segment.value.type === 'service' && !segment.value.service_id) return
  try {
    count.value = (await api<{ count: number }>(`${path}/preview`, { method: 'POST', json: { segment: segment.value } })).count
  } catch {
    count.value = null
  }
}
watch(segment, () => {
  clearTimeout(timer)
  timer = setTimeout(refreshCount, 300)
}, { deep: true })

function payload() {
  const v = form.values
  return { name: v.name, subject: v.subject, body: v.body, segment: segment.value }
}

async function persist(): Promise<Campaign | null> {
  let saved: Campaign | null = null
  const ok = await form.submit(async () => {
    saved = await api<Campaign>(editing ? `${path}/${campaignId}` : path, { method: editing ? 'PATCH' : 'POST', json: payload() })
  })
  return ok ? saved : null
}

async function save() {
  message.value = ''
  if (await persist()) await router.push(`/business/${businessId}/campaigns`)
}

async function sendTest() {
  message.value = ''
  const c = await persist()
  if (!c) return
  const r = await api<{ sent_to: string }>(`${path}/${c.id}/test`, { method: 'POST' })
  message.value = `Tesztlevél elküldve ide: ${r.sent_to}`
  if (!editing) await router.replace(`/business/${businessId}/campaigns/${c.id}`)
}

async function send() {
  message.value = ''
  if (!window.confirm(`Kiküldöd a kampányt${count.value !== null ? ` ${count.value} ügyfélnek` : ''}? Ez nem vonható vissza.`)) return
  const c = await persist()
  if (!c) return
  try {
    const r = await api<{ recipients: number }>(`${path}/${c.id}/send`, { method: 'POST' })
    window.alert(`Kiküldve ${r.recipients} címzettnek.`)
    await router.push(`/business/${businessId}/campaigns`)
  } catch (e) {
    form.message.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}
</script>

<template>
  <PageHeader :title="editing ? (readonly ? 'Kampány' : 'Kampány szerkesztése') : 'Új kampány'">
    <template #actions><v-btn variant="outlined" :to="`/business/${businessId}/campaigns`">← Kampányok</v-btn></template>
  </PageHeader>

  <LoadingSpinner v-if="loading" />
  <v-card tag="form" v-else novalidate @submit.prevent="save" class="mw-720 pa-6">
    <FormMessage :text="message" tone="ok" />
    <FormMessage :text="form.message.value || form.error('campaign')" />
    <p v-if="readonly" class="mb-4 rounded-lg bg-surface-variant px-4 py-3 text-body-medium font-weight-medium text-medium-emphasis">Kiküldött kampány nem módosítható.</p>

    <v-text-field label="Belső név" :error-messages="form.error('name')" id="name" v-model="form.values.name" :disabled="readonly" placeholder="pl. Őszi akció" />

    <v-select label="Kinek szól?" :error-messages="form.error('segment.type')" id="type" :items="Object.entries(SEGMENT_LABEL).map(([key, label]) => ({ title: `${label}`, value: key }))" v-model="form.values.type" :disabled="readonly" />
    <v-text-field type="number" :label="form.values.type === 'inactive' ? 'Ennyi napja nem járt' : 'Az első foglalása ennyi napon belül volt'" :error-messages="form.error('segment.days')" id="days" v-model.number="form.values.days" min="1" max="3650" :disabled="readonly" v-if="form.values.type === 'inactive' || form.values.type === 'new'" class="w-32" />
    <v-select label="Szolgáltatás" :error-messages="form.error('segment.service_id')" id="svc" :items="[{ name: 'Válassz…', id: null }, ...services]" item-title="name" item-value="id" v-model="form.values.service_id" :disabled="readonly" v-if="form.values.type === 'service'" />
    <p class="mt-n2 mb-4 text-body-medium text-medium-emphasis">Címzettek: <b >{{ count === null ? '–' : count }}</b> ügyfél</p>

    <v-text-field label="Tárgy" :error-messages="form.error('subject')" hint="A {nev} az ügyfél nevére cserélődik." persistent-hint id="subject" v-model="form.values.subject" :disabled="readonly" />
    <v-textarea label="Levél szövege" :error-messages="form.error('body')" hint="Sima szöveg (HTML nélkül); a {nev} az ügyfél nevére cserélődik. A levél alján automatikusan ott a foglalási link és a leiratkozás." persistent-hint id="body" v-model="form.values.body" :disabled="readonly" class="h-48 py-3" />

    <div v-if="!readonly" class="d-flex flex-wrap ga-3">
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Piszkozat mentése</v-btn>
      <v-btn variant="outlined" type="button" :disabled="form.busy.value" @click="sendTest">Tesztlevél nekem</v-btn>
      <v-btn variant="outlined" type="button" :disabled="form.busy.value || count === 0" @click="send">Kiküldés</v-btn>
    </div>
  </v-card>
</template>
