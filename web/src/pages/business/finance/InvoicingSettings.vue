<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface Settings {
  enabled: boolean
  provider: 'billingo' | 'szamlazzhu'
  document_type: 'invoice' | 'receipt'
  invoice_mode: 'auto' | 'manual'
  has_api_key: boolean
  has_agent_key: boolean
  block_id: number | null
  receipt_block_id: number | null
  vat: string
  auto_send: boolean
  voucher_vat_mode: string
  vat_codes: string[]
}
interface Block {
  id: number
  label: string
  type: string
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}/invoicing-settings`

const settings = ref<Settings | null>(null)
const blocks = ref<Block[]>([])
const blockError = ref('')
const agentMessage = ref('')
const agentOk = ref(false)
const saved = ref(false)
const form = useForm({ enabled: false, provider: 'billingo' as 'billingo' | 'szamlazzhu', agent_key: '', document_type: 'invoice', invoice_mode: 'auto', api_key: '', block_id: null as number | null, receipt_block_id: null as number | null, vat: 'AAM', auto_send: true, voucher_vat_mode: 'on_sale' })

function apply(s: Settings) {
  settings.value = s
  Object.assign(form.values, { enabled: s.enabled, provider: s.provider, agent_key: '', document_type: s.document_type, invoice_mode: s.invoice_mode, api_key: '', block_id: s.block_id, receipt_block_id: s.receipt_block_id, vat: s.vat, auto_send: s.auto_send, voucher_vat_mode: s.voucher_vat_mode })
}

onMounted(async () => {
  apply(await api<Settings>(base))
  if (settings.value?.has_api_key) await loadBlocks()
})

// Számlázz.hu Agent-kulcs ellenőrzése (a most megadott kulccsal, üresen a mentettel).
async function testAgent() {
  agentMessage.value = ''
  agentOk.value = false
  try {
    await api(`${base}/test-szamlazz`, { method: 'POST', json: { agent_key: form.values.agent_key || null } })
    agentOk.value = true
    agentMessage.value = 'A kulcs érvényes.'
  } catch (e) {
    agentMessage.value = e instanceof Error ? e.message : 'A kulcs ellenőrzése sikertelen.'
  }
}

// Kapcsolat-teszt + tömbök: a most megadott kulccsal, üresen a mentettel.
async function loadBlocks() {
  blockError.value = ''
  try {
    blocks.value = await api<Block[]>(`${base}/billingo-blocks`, { method: 'POST', json: { api_key: form.values.api_key || null } })
  } catch (e) {
    blocks.value = []
    blockError.value = e instanceof Error ? e.message : 'A kulcs ellenőrzése sikertelen.'
  }
}

async function save() {
  saved.value = false
  const v = form.values
  const ok = await form.submit(async () => {
    apply(await api<Settings>(base, { method: 'PUT', json: { enabled: v.enabled, provider: v.provider, document_type: v.document_type, invoice_mode: v.invoice_mode, api_key: v.api_key || null, agent_key: v.agent_key || null, block_id: v.block_id, receipt_block_id: v.receipt_block_id, vat: v.vat, auto_send: v.auto_send, voucher_vat_mode: v.voucher_vat_mode } }))
  })
  saved.value = ok
}
</script>

<template>
  <PageHeader title="Számlázási beállítások" subtitle="A bizonylatokat a saját számlázó fiókodba (Billingo vagy Számlázz.hu) állítjuk ki." />

  <LoadingSpinner v-if="!settings" />
  <v-card tag="form" v-else novalidate @submit.prevent="save" class="mw-720 pa-6">
    <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
    <FormMessage :text="form.message.value || form.error('enabled') || form.error('provider')" />
    <v-select label="Számlázó szolgáltató" :error-messages="form.error('provider')" id="prov" :items="[{ title: 'Billingo', value: 'billingo' }, { title: 'Számlázz.hu', value: 'szamlazzhu' }]" v-model="form.values.provider" />

    <v-checkbox v-model="form.values.enabled" label="Számlázás bekapcsolva" class="mb-4 font-weight-medium" />

    <div v-if="form.values.provider === 'szamlazzhu'" class="mb-4">
      <v-text-field
        label="Számlázz.hu Számla Agent kulcs"
        type="password"
        id="agent"
        v-model="form.values.agent_key"
        autocomplete="off"
        :placeholder="settings.has_agent_key ? '••••••••' : ''"
        :error-messages="form.error('agent_key')"
        :hint="settings.has_agent_key ? 'Már van mentett kulcs – csak akkor írd be újra, ha cserélni szeretnéd.' : 'A Számlázz.hu Beállítások → Számla Agent oldalán generálható.'"
        persistent-hint
      >
        <template #append><v-btn variant="outlined" type="button" @click="testAgent">Ellenőrzés</v-btn></template>
      </v-text-field>
      <v-alert v-if="agentMessage" :type="agentOk ? 'success' : 'error'" density="compact" class="mt-2">{{ agentMessage }}</v-alert>
    </div>

    <div v-if="form.values.provider === 'billingo'" class="mb-4">
      <v-text-field
        label="Billingo API-kulcs"
        type="password"
        id="key"
        v-model="form.values.api_key"
        autocomplete="off"
        :placeholder="settings.has_api_key ? '••••••••' : ''"
        :error-messages="form.error('api_key')"
        :hint="settings.has_api_key ? 'Már van mentett kulcs – csak akkor írd be újra, ha cserélni szeretnéd.' : 'A Billingo Beállítások → API menüjéből.'"
        persistent-hint
      >
        <template #append><v-btn variant="outlined" type="button" @click="loadBlocks">Ellenőrzés</v-btn></template>
      </v-text-field>
      <v-alert v-if="blockError" type="error" density="compact" class="mt-2">{{ blockError }}</v-alert>
    </div>

    <div class="d-grid gc-4 cols-sm-2">
      <v-select label="Számlatömb" :error-messages="form.error('block_id')" id="blk" :items="[{ label: 'Válassz…', id: null }, ...blocks.filter((x) => x.type !== 'receipt')]" item-title="label" item-value="id" v-model="form.values.block_id" v-if="form.values.provider === 'billingo'" />
      <v-select label="Nyugtatömb" :error-messages="form.error('receipt_block_id')" hint="csak nyugtához" persistent-hint id="rblk" :items="[{ label: 'Nincs', id: null }, ...blocks.filter((x) => x.type === 'receipt')]" item-title="label" item-value="id" v-model="form.values.receipt_block_id" v-if="form.values.provider === 'billingo'" />
      <v-select label="Bizonylat típusa" :error-messages="form.error('document_type')" id="dt" :items="[{ title: 'Számla', value: 'invoice' }, { title: 'Nyugta', value: 'receipt' }]" v-model="form.values.document_type" />
      <v-select label="Alapértelmezett ÁFA" :error-messages="form.error('vat')" id="vat" :items="settings.vat_codes.map((c) => ({ title: `${c}`, value: c }))" v-model="form.values.vat" />
      <v-select label="Kiállítás módja" :error-messages="form.error('invoice_mode')" hint="Automatikusan: online fizetéskor és a pénztárban azonnal." persistent-hint id="im" :items="[{ title: 'Automatikus', value: 'auto' }, { title: 'Kézi', value: 'manual' }]" v-model="form.values.invoice_mode" />
      <v-select label="Utalvány ÁFA" :error-messages="form.error('voucher_vat_mode')" id="vm" :items="[{ title: 'Eladáskor', value: 'on_sale' }, { title: 'Beváltáskor', value: 'on_redemption' }]" v-model="form.values.voucher_vat_mode" />
    </div>
    <v-checkbox v-model="form.values.auto_send" label="A számlázó küldje ki e-mailben a vevőnek" class="mb-5" />
    <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
  </v-card>
</template>
