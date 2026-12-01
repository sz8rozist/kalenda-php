<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface PaymentSettings {
  deposit_type: 'none' | 'percentage' | 'full'
  deposit_percentage: number | null
  refund_cutoff_hours: number
  online_payments_available: boolean
  online_payments_enabled: boolean
  platform_fee_percent: number
  stripe_connect: { connected: boolean; charges_enabled: boolean; payouts_enabled: boolean; details_submitted: boolean }
}

const route = useRoute()
const businessId = route.params.businessId
const base = `/businesses/${businessId}`
const store = useBusinessStore()

const settings = ref<PaymentSettings | null>(null)
const message = ref('')
const error = ref('')
const form = useForm({ deposit_type: 'none', deposit_percentage: 30 as number | null, refund_cutoff_hours: 24 })

function apply(s: PaymentSettings) {
  settings.value = s
  Object.assign(form.values, { deposit_type: s.deposit_type, deposit_percentage: s.deposit_percentage ?? 30, refund_cutoff_hours: s.refund_cutoff_hours })
}

onMounted(async () => {
  // Visszatérés a Stripe onboardingból: a fiók állapotát a szerver frissíti.
  if (route.query.stripe) {
    try {
      await api(`${base}/stripe-connect/sync`, { method: 'POST' })
    } catch {
      /* a szinkron nem kritikus: a webhook is frissíti */
    }
  }
  apply(await api<PaymentSettings>(`${base}/payment-settings`))
})

async function run(action: () => Promise<unknown>, ok: string) {
  message.value = ''
  error.value = ''
  try {
    await action()
    if (ok) message.value = ok
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}

const toggleOnline = (enabled: boolean) =>
  run(async () => {
    apply(await api<PaymentSettings>(`${base}/payment-settings/online-payments`, { method: 'PUT', json: { enabled } }))
    await store.load(String(businessId), true)
  }, enabled ? 'Az online fizetés bekapcsolva.' : 'Az online fizetés kikapcsolva.')

const openLink = (path: string) =>
  run(async () => {
    const r = await api<{ url: string }>(`${base}/stripe-connect/${path}`, { method: 'POST' })
    window.location.href = r.url
  }, '')

async function save() {
  message.value = ''
  const v = form.values
  const ok = await form.submit(async () => {
    apply(await api<PaymentSettings>(`${base}/payment-settings`, { method: 'PUT', json: { deposit_type: v.deposit_type, deposit_percentage: v.deposit_type === 'percentage' ? v.deposit_percentage : null, refund_cutoff_hours: v.refund_cutoff_hours } }))
    await store.load(String(businessId), true)
  })
  if (ok) message.value = 'A beállítások mentve.'
}
</script>

<template>
  <PageHeader title="Online fizetés" subtitle="Előleg és teljes előre fizetés a foglaláskor; a pénz közvetlenül a Stripe-fiókodra érkezik." />

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />

  <LoadingSpinner v-if="!settings" />
  <template v-else>
    <p v-if="!settings.online_payments_available" class="mb-5 rounded-lg bg-warn-soft px-4 py-3 text-body-medium font-weight-medium text-warning">Az online fizetés jelenleg nem érhető el a platformon.</p>

    <div class="d-grid align-start ga-5 cols-lg-2">
      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Stripe-fiók</h2>
        <ul class="mb-4 mt-0 list-none pa-0 text-body-medium">
          <li>Összekötve: <b :class="settings.stripe_connect.connected ? 'text-success' : 'text-medium-emphasis'">{{ settings.stripe_connect.connected ? 'igen' : 'nem' }}</b></li>
          <li>Kártyás fizetés fogadása: <b :class="settings.stripe_connect.charges_enabled ? 'text-success' : 'text-medium-emphasis'">{{ settings.stripe_connect.charges_enabled ? 'engedélyezve' : 'még nem' }}</b></li>
          <li>Kifizetések: <b :class="settings.stripe_connect.payouts_enabled ? 'text-success' : 'text-medium-emphasis'">{{ settings.stripe_connect.payouts_enabled ? 'engedélyezve' : 'még nem' }}</b></li>
        </ul>
        <p class="mt-0 text-body-medium text-medium-emphasis">A platform {{ settings.platform_fee_percent }}% jutalékot von le minden online fizetésből.</p>
        <div class="d-flex flex-wrap ga-3">
          <v-btn color="primary" type="button" :disabled="!settings.online_payments_available || !settings.online_payments_enabled" @click="openLink('onboarding-link')">{{ settings.stripe_connect.connected ? 'Regisztráció folytatása' : 'Stripe-fiók összekötése' }}</v-btn>
          <v-btn variant="outlined" v-if="settings.stripe_connect.details_submitted" type="button" @click="openLink('dashboard-link')">Stripe irányítópult</v-btn>
        </div>
        <p v-if="!settings.online_payments_enabled" class="mb-0 mt-3 text-body-medium text-medium-emphasis">Az online fizetés ki van kapcsolva – a Stripe-fiók összekötéséhez előbb kapcsold be a kapcsolóval.</p>
      </v-card>

      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Kapcsoló</h2>
        <v-checkbox :checked="settings.online_payments_enabled" :disabled="!settings.online_payments_available" @change="toggleOnline(($event.target as HTMLInputElement).checked)" label="Online fizetés bekapcsolva" class="mb-2 font-weight-medium" />
        <p class="mb-0 mt-0 text-body-medium text-medium-emphasis">Kikapcsolva a rendszer sem előleget, sem bérlet / utalvány vásárlást nem kér online.</p>
      </v-card>

      <v-card tag="form" novalidate @submit.prevent="save" class="span-lg-2 pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Előleg</h2>
        <FormMessage :text="form.message.value || form.error('deposit_type')" />
        <p v-if="!settings.online_payments_enabled" class="mb-3 mt-0 text-body-medium text-medium-emphasis">Az online fizetés ki van kapcsolva, ezért az előleg nem állítható. Kapcsold be a kapcsolóval.</p>
        <fieldset class="ma-0 min-w-0 border-0 pa-0" :disabled="!settings.online_payments_enabled">
        <div class="d-grid gc-4 cols-sm-3">
          <v-select label="Előleg típusa" :error-messages="form.error('deposit_type')" id="dt" :items="[{ title: 'Nincs', value: 'none' }, { title: 'Százalékos', value: 'percentage' }, { title: 'Teljes előre fizetés', value: 'full' }]" v-model="form.values.deposit_type" />
          <v-text-field type="number" label="Százalék" :error-messages="form.error('deposit_percentage')" id="dp" v-model.number="form.values.deposit_percentage" min="1" max="100" v-if="form.values.deposit_type === 'percentage'" />
          <v-text-field type="number" label="Visszatérítési határidő (óra)" :error-messages="form.error('refund_cutoff_hours')" hint="Ennyi órán belül a foglalás kezdetéhez már nem jár vissza az előleg." persistent-hint id="rc" v-model.number="form.values.refund_cutoff_hours" min="0" max="168" />
        </div>
        </fieldset>
        <v-btn color="primary" type="submit" :disabled="form.busy.value || !settings.online_payments_enabled">Mentés</v-btn>
      </v-card>
    </div>
  </template>
</template>
