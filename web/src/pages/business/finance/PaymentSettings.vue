<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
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
    <p v-if="!settings.online_payments_available" class="mb-5 rounded-xl bg-warn-soft px-4 py-3 text-sm font-semibold text-warn">Az online fizetés jelenleg nem érhető el a platformon.</p>

    <div class="grid items-start gap-5 lg:grid-cols-2">
      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Stripe-fiók</h2>
        <ul class="mb-4 mt-0 list-none p-0 text-sm">
          <li>Összekötve: <b :class="settings.stripe_connect.connected ? 'text-ok' : 'text-muted'">{{ settings.stripe_connect.connected ? 'igen' : 'nem' }}</b></li>
          <li>Kártyás fizetés fogadása: <b :class="settings.stripe_connect.charges_enabled ? 'text-ok' : 'text-muted'">{{ settings.stripe_connect.charges_enabled ? 'engedélyezve' : 'még nem' }}</b></li>
          <li>Kifizetések: <b :class="settings.stripe_connect.payouts_enabled ? 'text-ok' : 'text-muted'">{{ settings.stripe_connect.payouts_enabled ? 'engedélyezve' : 'még nem' }}</b></li>
        </ul>
        <p class="mt-0 text-sm text-muted">A platform {{ settings.platform_fee_percent }}% jutalékot von le minden online fizetésből.</p>
        <div class="flex flex-wrap gap-3">
          <button type="button" class="btn-primary" :disabled="!settings.online_payments_available || !settings.online_payments_enabled" @click="openLink('onboarding-link')">{{ settings.stripe_connect.connected ? 'Regisztráció folytatása' : 'Stripe-fiók összekötése' }}</button>
          <button v-if="settings.stripe_connect.details_submitted" type="button" class="btn-ghost" @click="openLink('dashboard-link')">Stripe irányítópult</button>
        </div>
        <p v-if="!settings.online_payments_enabled" class="mb-0 mt-3 text-sm text-muted">Az online fizetés ki van kapcsolva – a Stripe-fiók összekötéséhez előbb kapcsold be a kapcsolóval.</p>
      </section>

      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Kapcsoló</h2>
        <label class="mb-2 flex items-center gap-2 text-sm font-semibold">
          <input type="checkbox" class="size-[18px] accent-brand" :checked="settings.online_payments_enabled" :disabled="!settings.online_payments_available" @change="toggleOnline(($event.target as HTMLInputElement).checked)" /> Online fizetés bekapcsolva
        </label>
        <p class="mb-0 mt-0 text-sm text-muted">Kikapcsolva a rendszer sem előleget, sem bérlet / utalvány vásárlást nem kér online.</p>
      </section>

      <form class="card lg:col-span-2" novalidate @submit.prevent="save">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Előleg</h2>
        <FormMessage :text="form.message.value || form.error('deposit_type')" />
        <p v-if="!settings.online_payments_enabled" class="mb-3 mt-0 text-sm text-muted">Az online fizetés ki van kapcsolva, ezért az előleg nem állítható. Kapcsold be a kapcsolóval.</p>
        <fieldset class="m-0 min-w-0 border-0 p-0" :disabled="!settings.online_payments_enabled">
        <div class="grid gap-x-4 sm:grid-cols-3">
          <FormField label="Előleg típusa" for="dt" :error="form.error('deposit_type')">
            <select id="dt" v-model="form.values.deposit_type" class="input"><option value="none">Nincs</option><option value="percentage">Százalékos</option><option value="full">Teljes előre fizetés</option></select>
          </FormField>
          <FormField v-if="form.values.deposit_type === 'percentage'" label="Százalék" for="dp" :error="form.error('deposit_percentage')"><input id="dp" v-model.number="form.values.deposit_percentage" class="input" type="number" min="1" max="100" /></FormField>
          <FormField label="Visszatérítési határidő (óra)" for="rc" :error="form.error('refund_cutoff_hours')" hint="Ennyi órán belül a foglalás kezdetéhez már nem jár vissza az előleg.">
            <input id="rc" v-model.number="form.values.refund_cutoff_hours" class="input" type="number" min="0" max="168" />
          </FormField>
        </div>
        </fieldset>
        <button type="submit" class="btn-primary" :disabled="form.busy.value || !settings.online_payments_enabled">Mentés</button>
      </form>
    </div>
  </template>
</template>
