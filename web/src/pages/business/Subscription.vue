<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { api, ApiError } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

interface State {
  current_plan: string
  subscription: { plan: string; status: string; trial_ends_at: string | null; current_period_end: string | null; canceling: boolean } | null
  plans: Record<string, { name: string; price: number; limits: Record<string, number | boolean> }>
  billing_live: boolean
}

const route = useRoute()
const router = useRouter()
const businessId = route.params.businessId
const base = `/businesses/${businessId}/subscription`
const business = useBusinessStore()

const state = ref<State | null>(null)
const busy = ref(false)
const message = ref('')
const error = ref('')
/** A Stripe Checkoutból visszatérve (…/success?session_id=…) azonnal szinkronizálunk, hogy ne a régi csomagot lássa. */
const returning = route.path.endsWith('/success') && typeof route.query.session_id === 'string'

onMounted(async () => {
  try {
    if (returning) {
      state.value = await api<State>(`${base}/confirm`, { method: 'POST', json: { session_id: route.query.session_id } })
      message.value = 'Köszönjük! Az előfizetésed aktív.'
      await business.load(businessId as string, true)
      await router.replace(`/business/${businessId}/subscription`)
    } else {
      state.value = await api<State>(base)
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Az előfizetés nem tölthető be.'
  }
})

async function go(path: string, json?: unknown) {
  busy.value = true
  error.value = ''
  try {
    const res = await api<{ url: string }>(`${base}/${path}`, { method: 'POST', json })
    window.location.href = res.url
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Hiba történt.'
    busy.value = false
  }
}

async function change(path: 'cancel' | 'resume', ok: string) {
  if (path === 'cancel' && !window.confirm('Lemondod az előfizetést? A folyó időszak végéig használhatod, utána a fiókod csomagválasztásig zárolódik.')) return
  busy.value = true
  error.value = ''
  message.value = ''
  try {
    state.value = await api<State>(`${base}/${path}`, { method: 'POST' })
    message.value = ok
    await business.load(businessId as string, true)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Hiba történt.'
  } finally {
    busy.value = false
  }
}

const day = (iso: string | null) => (iso ? iso.slice(0, 10) : '')
const planName = (k: string) => state.value?.plans[k]?.name ?? (k === 'expired' ? 'Lejárt' : k)
const huf = (n: number) => `${n.toLocaleString('hu-HU')} Ft`
const features = (key: string): string[] => {
  const p = state.value?.plans[key]
  if (!p) return []
  const n = (v: number | boolean | undefined, one: string, suffix: string) => (Number(v) === -1 ? one : `${v} ${suffix}`)
  return [
    n(p.limits.staff, 'Korlátlan alkalmazott', 'alkalmazott'),
    n(p.limits.services, 'Korlátlan szolgáltatás', 'szolgáltatás'),
    n(p.limits.appointments_per_month, 'Korlátlan foglalás', 'foglalás / hó'),
    ...(key === 'professional' ? ['Minden Basic funkció', 'Számlázás, készlet, munkaidő és bér, kampányok, riportok'] : ['Naptár, várólista, ügyféltörzs, pénztár, kiadások']),
  ]
}
</script>

<template>
  <PageHeader title="Előfizetés" subtitle="A Kalenda csomagod és a számlázás." />

  <FormMessage :text="message" tone="ok" />
  <FormMessage :text="error" />
  <LoadingSpinner v-if="!state && !error" />

  <template v-if="state">
    <v-card tag="section" class="mb-6 mw-760 pa-6">
      <div class="d-flex flex-wrap align-center justify-space-between ga-3">
        <div>
          <div class="text-body-small font-weight-medium text-medium-emphasis">Jelenlegi csomag</div>
          <div class="font-display text-headline-small font-weight-bold">{{ planName(state.current_plan) }}</div>
          <p v-if="state.current_plan === 'trial' && state.subscription?.trial_ends_at" class="ma-0 text-body-medium text-medium-emphasis">A próbaidő vége: {{ day(state.subscription.trial_ends_at) }}</p>
          <p v-else-if="state.current_plan === 'expired'" class="ma-0 text-body-medium font-weight-medium text-error">A próbaidő vagy az előfizetés lejárt – válassz csomagot a folytatáshoz.</p>
          <p v-else-if="state.subscription?.current_period_end" class="ma-0 text-body-medium text-medium-emphasis">
            {{ state.subscription.canceling ? 'Megszűnik' : 'Következő megújulás' }}: {{ day(state.subscription.current_period_end) }}
          </p>
          <p v-if="state.subscription?.status === 'past_due'" class="mb-0 mt-1 text-body-medium font-weight-medium text-error">A legutóbbi fizetés nem sikerült – frissítsd a kártyádat.</p>
        </div>
        <div v-if="state.billing_live && state.subscription?.plan && !['trial', 'expired'].includes(state.subscription.plan)" class="d-flex flex-wrap ga-2">
          <v-btn variant="outlined" type="button" :disabled="busy" @click="go('portal')">Kártya és számlák</v-btn>
          <v-btn color="primary" v-if="state.subscription.canceling" type="button" :disabled="busy" @click="change('resume', 'A lemondás visszavonva.')">Lemondás visszavonása</v-btn>
          <v-btn variant="outlined" v-else type="button" :disabled="busy" @click="change('cancel', 'Az előfizetés lemondva.')">Lemondás</v-btn>
        </div>
      </div>
      <p v-if="state.subscription?.canceling" class="mb-0 mt-3 rounded-lg bg-warn-soft px-4 py-3 text-body-medium font-weight-medium text-warning">Az előfizetésed le van mondva: az időszak végéig használhatod.</p>
    </v-card>

    <p v-if="!state.billing_live" class="mb-6 mw-760 rounded-lg bg-brand-soft px-4 py-3 text-body-medium font-weight-medium text-primary">Az online fizetés még nem érhető el – addig minden funkciót használhatsz.</p>

    <div class="d-grid mw-760 ga-4 cols-sm-2">
      <v-card tag="article" v-for="key in ['basic', 'professional']" :key="key" :class="state.current_plan === key ? 'bc-brand' : ''" class="d-flex flex-column ga-3 pa-6">
        <h2 class="ma-0 font-display text-title-large font-weight-bold">{{ planName(key) }}</h2>
        <div class="font-display text-headline-medium font-weight-bold">{{ huf(state.plans[key]!.price) }}<small class="text-body-large font-weight-medium text-medium-emphasis"> / hó</small></div>
        <ul class="ma-0 flex-grow-1 list-disc ps-5 text-body-medium text-medium-emphasis">
          <li v-for="f in features(key)" :key="f">{{ f }}</li>
        </ul>
        <span v-if="state.current_plan === key" class="text-body-medium font-weight-bold text-primary">Ez a jelenlegi csomagod</span>
        <v-btn color="primary" v-else type="button" :disabled="busy || !state.billing_live" @click="go('checkout', { plan: key })">Ezt választom</v-btn>
      </v-card>
    </div>
  </template>
</template>
