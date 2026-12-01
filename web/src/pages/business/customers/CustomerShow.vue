<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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
    <template #actions><v-btn variant="outlined" :to="`/business/${businessId}/customers`">← Ügyfelek</v-btn></template>
  </PageHeader>

  <LoadingSpinner v-if="!detail" />
  <template v-else>
    <p v-if="detail.no_show_protection.flagged" class="mb-5 rounded-lg bg-warn-soft px-4 py-3 text-body-medium font-weight-medium text-warning">
      {{ detail.no_show_protection.threshold }} vagy több nem megjelenés miatt online foglaláskor előleget kér a rendszer – hacsak nem mentesíted.
    </p>

    <div class="mb-6 d-grid ga-3 cols-sm-5">
      <v-card v-for="s in [
        { label: 'Foglalás', value: detail.stats.total },
        { label: 'Teljesített', value: detail.stats.completed },
        { label: 'Nem jelent meg', value: detail.stats.no_show },
        { label: 'Lemondott', value: detail.stats.cancelled },
        { label: 'Költés', value: formatHuf(detail.stats.total_spent_huf) },
      ]" :key="s.label" class="pa-4">
        <div class="text-body-small font-weight-medium text-medium-emphasis">{{ s.label }}</div>
        <div class="font-display text-title-large font-weight-bold">{{ s.value }}</div>
      </v-card>
    </div>

    <div class="d-grid align-start ga-5 cols-lg-2">
      <v-card tag="section" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Foglalások</h2>
        <p v-if="appointments.length === 0" class="text-body-medium text-medium-emphasis">Nincs foglalás.</p>
        <ul v-else class="ma-0 list-none pa-0">
          <li v-for="a in appointments" :key="a.id" class="d-flex align-center justify-space-between ga-3 border-b bc-soft py-3 last-nb">
            <div class="text-body-medium">
              <RouterLink :to="`/business/${businessId}/appointments/${a.id}`" class="font-weight-medium text-primary text-decoration-none">{{ a.service_name }}</RouterLink>
              <div class="text-medium-emphasis">{{ dateOf(a.starts_at) }} {{ timeOf(a.starts_at) }} · {{ a.staff_name }}{{ a.price_huf ? ' · ' + formatHuf(a.price_huf) : '' }}</div>
            </div>
            <span class="flex-shrink-0 rounded-pill bg-surface-variant px-3 py-1 text-body-small font-weight-medium">{{ STATUS_LABEL[a.status] }}</span>
          </li>
        </ul>
        <div v-if="page.totalPages > 1" class="mt-3 d-flex align-center ga-3 text-body-medium">
          <v-btn variant="outlined" type="button" :disabled="page.number === 0" @click="loadAppointments(page.number - 1)">←</v-btn>
          <span class="text-medium-emphasis">{{ page.number + 1 }} / {{ page.totalPages }}</span>
          <v-btn variant="outlined" type="button" :disabled="page.number + 1 >= page.totalPages" @click="loadAppointments(page.number + 1)">→</v-btn>
        </div>
      </v-card>

      <div class="d-grid ga-5">
        <v-card tag="form" novalidate @submit.prevent="save" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Belső adatok</h2>
          <FormMessage v-if="saved" tone="ok" text="Mentve." />
          <FormMessage :text="form.message.value" />

          <v-textarea label="Belső jegyzet" :error-messages="form.error('internal_note')" hint="Csak te látod." persistent-hint id="note" v-model="form.values.internal_note" class="h-24 py-3" />
          <v-checkbox v-model="form.values.deposit_exempt" class="mb-3"><template #label><span><b>Előleg-mentes</b><br /><span class="text-medium-emphasis">A no-show védelem nem kér tőle előleget.</span></span></template></v-checkbox>
          <v-checkbox v-model="form.values.marketing_consent" class="mb-5"><template #label><span> <b>Marketing-hozzájárulás</b> <span v-if="detail.profile.marketing_consent_at" class="text-medium-emphasis"> (rögzítve: {{ detail.profile.marketing_consent_at }})</span><br /> <span class="text-medium-emphasis">Csak akkor jelöld be, ha az ügyfél ehhez írásban vagy személyesen hozzájárult.</span> </span></template></v-checkbox>

          <h3 class="mb-2 mt-5 font-display text-body-large font-weight-bold">Számlázási adatok</h3>
          <div class="d-grid gc-4 cols-sm-3">
            <v-text-field label="Irányítószám" :error-messages="form.error('billing_post_code')" id="post" v-model="form.values.billing_post_code" />
            <v-text-field label="Város" :error-messages="form.error('billing_city')" id="city" v-model="form.values.billing_city" class="span-sm-2" />
          </div>
          <v-text-field label="Utca, házszám" :error-messages="form.error('billing_address')" id="addr" v-model="form.values.billing_address" />
          <div class="d-grid gc-4 cols-sm-2">
            <v-text-field label="Adószám" :error-messages="form.error('billing_tax_number')" id="tax" v-model="form.values.billing_tax_number" />
            <v-text-field type="email" label="Bizonylat e-mail" :error-messages="form.error('billing_email')" hint="üresen az ügyfél e-mail címe" persistent-hint id="bmail" v-model="form.values.billing_email" />
          </div>
          <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
        </v-card>

        <v-card tag="section" v-if="detail.loyalty" class="pa-6">
          <h2 class="mb-1 mt-0 font-display text-title-large font-weight-bold">Hűségpontok</h2>
          <p class="mb-3 mt-0 text-body-medium text-medium-emphasis">
            Egyenleg: <b >{{ detail.loyalty.balance }} pont</b> · {{ detail.loyalty.reward_points }} pont = {{ formatHuf(detail.loyalty.reward_value_huf) }} kedvezmény
          </p>
          <FormMessage :text="loyaltyMessage" tone="ok" />
          <FormMessage :text="adjust.message.value || adjust.error('loyalty')" />
          <v-btn color="primary" type="button" :disabled="detail.loyalty.balance < detail.loyalty.reward_points" @click="redeem" class="mb-4">Jutalom beváltása</v-btn>
          <p v-if="detail.loyalty.transactions.length === 0" class="text-body-medium text-medium-emphasis">Még nincs pontmozgás.</p>
          <ul v-else class="ma-0 list-none pa-0 text-body-medium">
            <li v-for="t in detail.loyalty.transactions" :key="t.id" class="d-flex justify-space-between border-b bc-soft py-2 last-nb">
              <span>{{ LOYALTY_REASON[t.reason] ?? t.reason }}<span v-if="t.note" class="text-medium-emphasis"> · {{ t.note }}</span></span>
              <b :class="t.points < 0 ? 'text-error' : 'text-success'">{{ t.points > 0 ? '+' : '' }}{{ t.points }}</b>
            </li>
          </ul>
          <form class="mt-4 d-grid ga-3 border-t bc-soft pt-4 cols-sm-x28c928" novalidate @submit.prevent="adjustPoints">
            <v-text-field type="number" label="Pont (+/−)" :error-messages="adjust.error('points')" id="adjp" v-model.number="adjust.values.points" class="mb-0" />
            <v-text-field label="Indok" :error-messages="adjust.error('note')" id="adjn" v-model="adjust.values.note" class="mb-0" />
            <v-btn variant="outlined" type="submit" :disabled="adjust.busy.value" class="align-self-end">Módosítás</v-btn>
          </form>
        </v-card>
      </div>
    </div>
  </template>
</template>
