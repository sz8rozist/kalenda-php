<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { dateOf, timeOf } from '@/lib/dates'
import { STATUS_LABEL, type PageInfo } from '@/types/booking'
import { LOYALTY_REASON, type CustomerAppointment, type CustomerDetail } from '@/types/customer'
import { formatHuf } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const customerId = route.params.customerId
const path = `/businesses/${businessId}/customers/${customerId}`

const detail = ref<CustomerDetail | null>(null)
const appointments = ref<CustomerAppointment[]>([])
const page = ref<PageInfo>({ size: 20, number: 0, totalElements: 0, totalPages: 0 })
const saved = ref(false)
const loyaltyMessage = ref('')
const adjust = useForm({ points: null as number | null, note: '' })
const form = useForm({
  internal_note: '',
  deposit_exempt: false,
  marketing_consent: false,
  billing_post_code: '',
  billing_city: '',
  billing_address: '',
  billing_tax_number: '',
  billing_email: '',
})

function apply(d: CustomerDetail) {
  detail.value = d
  const p = d.profile
  Object.assign(form.values, {
    internal_note: p.internal_note ?? '',
    deposit_exempt: p.deposit_exempt,
    marketing_consent: p.marketing_consent,
    billing_post_code: p.billing_post_code ?? '',
    billing_city: p.billing_city ?? '',
    billing_address: p.billing_address ?? '',
    billing_tax_number: p.billing_tax_number ?? '',
    billing_email: p.billing_email ?? '',
  })
}

async function loadAppointments(n: number) {
  const res = await api<{ appointments: { content: CustomerAppointment[]; page: PageInfo } }>(`${path}/appointments?page=${n}`)
  appointments.value = res.appointments.content
  page.value = res.appointments.page
}

async function reload() {
  apply(await api<CustomerDetail>(path))
}

async function redeem() {
  if (!detail.value?.loyalty || !window.confirm(`Beváltod a jutalmat (${detail.value.loyalty.reward_points} pont)? Ne felejtsd el a ${formatHuf(detail.value.loyalty.reward_value_huf)} kedvezményt megadni.`)) return
  loyaltyMessage.value = ''
  try {
    const r = await api<{ discount_huf: number; balance: number }>(`${path}/loyalty/redeem`, { method: 'POST' })
    loyaltyMessage.value = `Beváltva – adj ${formatHuf(r.discount_huf)} kedvezményt. Új egyenleg: ${r.balance} pont.`
    await reload()
  } catch (e) {
    adjust.message.value = e instanceof Error ? e.message : 'Hiba történt.'
  }
}

async function adjustPoints() {
  loyaltyMessage.value = ''
  const ok = await adjust.submit(async () => {
    await api(`${path}/loyalty/adjust`, { method: 'POST', json: { points: adjust.values.points, note: adjust.values.note } })
  })
  if (ok) {
    adjust.values.points = null
    adjust.values.note = ''
    loyaltyMessage.value = 'A pontok módosítva.'
    await reload()
  }
}

onMounted(async () => {
  apply(await api<CustomerDetail>(path))
  await loadAppointments(0)
})

async function save() {
  saved.value = false
  // Az üres szöveg törli a mezőt, a küldetlen nem változik – az űrlap mindent elküld.
  const ok = await form.submit(async () => {
    apply(await api<CustomerDetail>(`${path}/profile`, { method: 'PATCH', json: { ...form.values } }))
  })
  saved.value = ok
}
</script>

<template>
  <PageHeader :title="detail?.customer.name ?? 'Ügyfél'" :subtitle="detail ? [detail.customer.email, detail.customer.phone].filter(Boolean).join(' · ') : ''">
    <template #actions><RouterLink :to="`/business/${businessId}/customers`" class="btn-ghost no-underline">← Ügyfelek</RouterLink></template>
  </PageHeader>

  <LoadingSpinner v-if="!detail" />
  <template v-else>
    <p v-if="detail.no_show_protection.flagged" class="mb-5 rounded-xl bg-warn-soft px-4 py-3 text-sm font-semibold text-warn">
      {{ detail.no_show_protection.threshold }} vagy több nem megjelenés miatt online foglaláskor előleget kér a rendszer – hacsak nem mentesíted.
    </p>

    <div class="mb-6 grid gap-3 sm:grid-cols-5">
      <div v-for="s in [
        { label: 'Foglalás', value: detail.stats.total },
        { label: 'Teljesített', value: detail.stats.completed },
        { label: 'Nem jelent meg', value: detail.stats.no_show },
        { label: 'Lemondott', value: detail.stats.cancelled },
        { label: 'Költés', value: formatHuf(detail.stats.total_spent_huf) },
      ]" :key="s.label" class="card !p-4">
        <div class="text-xs font-semibold text-muted">{{ s.label }}</div>
        <div class="font-display text-xl font-extrabold">{{ s.value }}</div>
      </div>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-2">
      <section class="card">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Foglalások</h2>
        <p v-if="appointments.length === 0" class="text-sm text-muted">Nincs foglalás.</p>
        <ul v-else class="m-0 list-none p-0">
          <li v-for="a in appointments" :key="a.id" class="flex items-center justify-between gap-3 border-b border-line-soft py-2.5 last:border-0">
            <div class="text-sm">
              <RouterLink :to="`/business/${businessId}/appointments/${a.id}`" class="font-semibold text-brand no-underline">{{ a.service_name }}</RouterLink>
              <div class="text-muted">{{ dateOf(a.starts_at) }} {{ timeOf(a.starts_at) }} · {{ a.staff_name }}{{ a.price_huf ? ' · ' + formatHuf(a.price_huf) : '' }}</div>
            </div>
            <span class="shrink-0 rounded-full bg-surface-2 px-2.5 py-0.5 text-xs font-semibold">{{ STATUS_LABEL[a.status] }}</span>
          </li>
        </ul>
        <div v-if="page.totalPages > 1" class="mt-3 flex items-center gap-3 text-sm">
          <button type="button" class="btn-ghost" :disabled="page.number === 0" @click="loadAppointments(page.number - 1)">←</button>
          <span class="text-muted">{{ page.number + 1 }} / {{ page.totalPages }}</span>
          <button type="button" class="btn-ghost" :disabled="page.number + 1 >= page.totalPages" @click="loadAppointments(page.number + 1)">→</button>
        </div>
      </section>

      <div class="grid gap-5">
        <form class="card" novalidate @submit.prevent="save">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Belső adatok</h2>
          <FormMessage v-if="saved" tone="ok" text="Mentve." />
          <FormMessage :text="form.message.value" />

          <FormField label="Belső jegyzet" for="note" :error="form.error('internal_note')" hint="Csak te látod.">
            <textarea id="note" v-model="form.values.internal_note" class="input !h-24 py-3" />
          </FormField>
          <label class="mb-3 flex items-start gap-2.5 text-sm">
            <input v-model="form.values.deposit_exempt" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
            <span><b>Előleg-mentes</b><br /><span class="text-muted">A no-show védelem nem kér tőle előleget.</span></span>
          </label>
          <label class="mb-5 flex items-start gap-2.5 text-sm">
            <input v-model="form.values.marketing_consent" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
            <span>
              <b>Marketing-hozzájárulás</b>
              <span v-if="detail.profile.marketing_consent_at" class="text-muted"> (rögzítve: {{ detail.profile.marketing_consent_at }})</span><br />
              <span class="text-muted">Csak akkor jelöld be, ha az ügyfél ehhez írásban vagy személyesen hozzájárult.</span>
            </span>
          </label>

          <h3 class="mb-2 mt-5 font-display text-base font-bold">Számlázási adatok</h3>
          <div class="grid gap-x-4 sm:grid-cols-3">
            <FormField label="Irányítószám" for="post" :error="form.error('billing_post_code')"><input id="post" v-model="form.values.billing_post_code" class="input" /></FormField>
            <FormField class="sm:col-span-2" label="Város" for="city" :error="form.error('billing_city')"><input id="city" v-model="form.values.billing_city" class="input" /></FormField>
          </div>
          <FormField label="Utca, házszám" for="addr" :error="form.error('billing_address')"><input id="addr" v-model="form.values.billing_address" class="input" /></FormField>
          <div class="grid gap-x-4 sm:grid-cols-2">
            <FormField label="Adószám" for="tax" :error="form.error('billing_tax_number')"><input id="tax" v-model="form.values.billing_tax_number" class="input" /></FormField>
            <FormField label="Bizonylat e-mail" for="bmail" :error="form.error('billing_email')" hint="üresen az ügyfél e-mail címe"><input id="bmail" v-model="form.values.billing_email" class="input" type="email" /></FormField>
          </div>
          <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
        </form>

        <section v-if="detail.loyalty" class="card">
          <h2 class="mb-1 mt-0 font-display text-xl font-bold">Hűségpontok</h2>
          <p class="mb-3 mt-0 text-sm text-muted">
            Egyenleg: <b class="text-ink">{{ detail.loyalty.balance }} pont</b> · {{ detail.loyalty.reward_points }} pont = {{ formatHuf(detail.loyalty.reward_value_huf) }} kedvezmény
          </p>
          <FormMessage :text="loyaltyMessage" tone="ok" />
          <FormMessage :text="adjust.message.value || adjust.error('loyalty')" />
          <button type="button" class="btn-primary mb-4" :disabled="detail.loyalty.balance < detail.loyalty.reward_points" @click="redeem">Jutalom beváltása</button>
          <p v-if="detail.loyalty.transactions.length === 0" class="text-sm text-muted">Még nincs pontmozgás.</p>
          <ul v-else class="m-0 list-none p-0 text-sm">
            <li v-for="t in detail.loyalty.transactions" :key="t.id" class="flex justify-between border-b border-line-soft py-2 last:border-0">
              <span>{{ LOYALTY_REASON[t.reason] ?? t.reason }}<span v-if="t.note" class="text-muted"> · {{ t.note }}</span></span>
              <b :class="t.points < 0 ? 'text-danger' : 'text-ok'">{{ t.points > 0 ? '+' : '' }}{{ t.points }}</b>
            </li>
          </ul>
          <form class="mt-4 grid gap-3 border-t border-line-soft pt-4 sm:grid-cols-[110px_1fr_auto]" novalidate @submit.prevent="adjustPoints">
            <FormField class="!mb-0" label="Pont (+/−)" for="adjp" :error="adjust.error('points')"><input id="adjp" v-model.number="adjust.values.points" class="input" type="number" /></FormField>
            <FormField class="!mb-0" label="Indok" for="adjn" :error="adjust.error('note')"><input id="adjn" v-model="adjust.values.note" class="input" /></FormField>
            <button type="submit" class="btn-ghost self-end" :disabled="adjust.busy.value">Módosítás</button>
          </form>
        </section>
      </div>
    </div>
  </template>
</template>
