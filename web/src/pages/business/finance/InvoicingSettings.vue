<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
  <form v-else class="card max-w-[720px]" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
    <FormMessage :text="form.message.value || form.error('enabled') || form.error('provider')" />
    <FormField label="Számlázó szolgáltató" for="prov" :error="form.error('provider')">
      <select id="prov" v-model="form.values.provider" class="input"><option value="billingo">Billingo</option><option value="szamlazzhu">Számlázz.hu</option></select>
    </FormField>

    <label class="mb-4 flex items-center gap-2 text-sm font-semibold"><input v-model="form.values.enabled" type="checkbox" class="size-[18px] accent-brand" /> Számlázás bekapcsolva</label>

    <FormField v-if="form.values.provider === 'szamlazzhu'" label="Számlázz.hu Számla Agent kulcs" for="agent" :error="form.error('agent_key')" :hint="settings.has_agent_key ? 'Már van mentett kulcs – csak akkor írd be újra, ha cserélni szeretnéd.' : 'A Számlázz.hu Beállítások → Számla Agent oldalán generálható.'">
      <div class="flex gap-2"><input id="agent" v-model="form.values.agent_key" class="input" type="password" autocomplete="off" :placeholder="settings.has_agent_key ? '••••••••' : ''" /><button type="button" class="btn-ghost shrink-0" @click="testAgent">Ellenőrzés</button></div>
      <p v-if="agentMessage" class="mt-1 text-[13px] font-semibold" :class="agentOk ? 'text-ok' : 'text-danger'">{{ agentMessage }}</p>
    </FormField>

    <FormField v-if="form.values.provider === 'billingo'" label="Billingo API-kulcs" for="key" :error="form.error('api_key')" :hint="settings.has_api_key ? 'Már van mentett kulcs – csak akkor írd be újra, ha cserélni szeretnéd.' : 'A Billingo Beállítások → API menüjéből.'">
      <div class="flex gap-2"><input id="key" v-model="form.values.api_key" class="input" type="password" autocomplete="off" :placeholder="settings.has_api_key ? '••••••••' : ''" /><button type="button" class="btn-ghost shrink-0" @click="loadBlocks">Ellenőrzés</button></div>
      <p v-if="blockError" class="mt-1 text-[13px] font-semibold text-danger">{{ blockError }}</p>
    </FormField>

    <div class="grid gap-x-4 sm:grid-cols-2">
      <FormField v-if="form.values.provider === 'billingo'" label="Számlatömb" for="blk" :error="form.error('block_id')">
        <select id="blk" v-model="form.values.block_id" class="input"><option :value="null">Válassz…</option><option v-for="b in blocks.filter((x) => x.type !== 'receipt')" :key="b.id" :value="b.id">{{ b.label }}</option></select>
      </FormField>
      <FormField v-if="form.values.provider === 'billingo'" label="Nyugtatömb" for="rblk" :error="form.error('receipt_block_id')" hint="csak nyugtához">
        <select id="rblk" v-model="form.values.receipt_block_id" class="input"><option :value="null">Nincs</option><option v-for="b in blocks.filter((x) => x.type === 'receipt')" :key="b.id" :value="b.id">{{ b.label }}</option></select>
      </FormField>
      <FormField label="Bizonylat típusa" for="dt" :error="form.error('document_type')"><select id="dt" v-model="form.values.document_type" class="input"><option value="invoice">Számla</option><option value="receipt">Nyugta</option></select></FormField>
      <FormField label="Alapértelmezett ÁFA" for="vat" :error="form.error('vat')"><select id="vat" v-model="form.values.vat" class="input"><option v-for="c in settings.vat_codes" :key="c" :value="c">{{ c }}</option></select></FormField>
      <FormField label="Kiállítás módja" for="im" :error="form.error('invoice_mode')" hint="Automatikusan: online fizetéskor és a pénztárban azonnal.">
        <select id="im" v-model="form.values.invoice_mode" class="input"><option value="auto">Automatikus</option><option value="manual">Kézi</option></select>
      </FormField>
      <FormField label="Utalvány ÁFA" for="vm" :error="form.error('voucher_vat_mode')"><select id="vm" v-model="form.values.voucher_vat_mode" class="input"><option value="on_sale">Eladáskor</option><option value="on_redemption">Beváltáskor</option></select></FormField>
    </div>
    <label class="mb-5 flex items-center gap-2 text-sm"><input v-model="form.values.auto_send" type="checkbox" class="size-[18px] accent-brand" /> A számlázó küldje ki e-mailben a vevőnek</label>
    <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
  </form>
</template>
