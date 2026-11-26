<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
    <template #actions><RouterLink :to="`/business/${businessId}/campaigns`" class="btn-ghost no-underline">← Kampányok</RouterLink></template>
  </PageHeader>

  <LoadingSpinner v-if="loading" />
  <form v-else class="card max-w-[720px]" novalidate @submit.prevent="save">
    <FormMessage :text="message" tone="ok" />
    <FormMessage :text="form.message.value || form.error('campaign')" />
    <p v-if="readonly" class="mb-4 rounded-xl bg-surface-2 px-4 py-3 text-sm font-semibold text-muted">Kiküldött kampány nem módosítható.</p>

    <FormField label="Belső név" for="name" :error="form.error('name')"><input id="name" v-model="form.values.name" class="input" :disabled="readonly" placeholder="pl. Őszi akció" /></FormField>

    <FormField label="Kinek szól?" for="type" :error="form.error('segment.type')">
      <select id="type" v-model="form.values.type" class="input" :disabled="readonly">
        <option v-for="(label, key) in SEGMENT_LABEL" :key="key" :value="key">{{ label }}</option>
      </select>
    </FormField>
    <FormField v-if="form.values.type === 'inactive' || form.values.type === 'new'" :label="form.values.type === 'inactive' ? 'Ennyi napja nem járt' : 'Az első foglalása ennyi napon belül volt'" for="days" :error="form.error('segment.days')">
      <input id="days" v-model.number="form.values.days" class="input !w-32" type="number" min="1" max="3650" :disabled="readonly" />
    </FormField>
    <FormField v-if="form.values.type === 'service'" label="Szolgáltatás" for="svc" :error="form.error('segment.service_id')">
      <select id="svc" v-model="form.values.service_id" class="input" :disabled="readonly">
        <option :value="null" disabled>Válassz…</option>
        <option v-for="s in services" :key="s.id" :value="s.id">{{ s.name }}</option>
      </select>
    </FormField>
    <p class="-mt-2 mb-4 text-sm text-muted">Címzettek: <b class="text-ink">{{ count === null ? '–' : count }}</b> ügyfél</p>

    <FormField label="Tárgy" for="subject" :error="form.error('subject')" hint="A {nev} az ügyfél nevére cserélődik.">
      <input id="subject" v-model="form.values.subject" class="input" :disabled="readonly" />
    </FormField>
    <FormField label="Levél szövege" for="body" :error="form.error('body')" hint="Sima szöveg (HTML nélkül); a {nev} az ügyfél nevére cserélődik. A levél alján automatikusan ott a foglalási link és a leiratkozás.">
      <textarea id="body" v-model="form.values.body" class="input !h-48 py-3" :disabled="readonly" />
    </FormField>

    <div v-if="!readonly" class="flex flex-wrap gap-3">
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Piszkozat mentése</button>
      <button type="button" class="btn-ghost" :disabled="form.busy.value" @click="sendTest">Tesztlevél nekem</button>
      <button type="button" class="btn-ghost" :disabled="form.busy.value || count === 0" @click="send">Kiküldés</button>
    </div>
  </form>
</template>
