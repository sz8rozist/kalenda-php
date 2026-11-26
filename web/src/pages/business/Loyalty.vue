<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { LOYALTY_REASON, type LoyaltyOverview } from '@/types/customer'
import { formatHuf } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const businessId = route.params.businessId
const base = `/business/${businessId}`

const overview = ref<LoyaltyOverview | null>(null)
const saved = ref(false)
const form = useForm({ loyalty_enabled: false, loyalty_points_per_1000_huf: 10, loyalty_reward_points: 500, loyalty_reward_value_huf: 2000 })

async function load() {
  overview.value = await api<LoyaltyOverview>(`/businesses/${businessId}/loyalty`)
  Object.assign(form.values, overview.value.settings)
}
onMounted(load)

async function save() {
  saved.value = false
  const ok = await form.submit(async () => {
    await api(`/businesses/${businessId}/loyalty/settings`, { method: 'PUT', json: { ...form.values } })
  })
  if (ok) {
    saved.value = true
    await load()
  }
}
</script>

<template>
  <PageHeader title="Hűségprogram" subtitle="Az ügyfelek a megtartott foglalások után pontot gyűjtenek, amit kedvezményre válthatnak." />

  <LoadingSpinner v-if="!overview" />
  <template v-else>
    <div class="mb-6 grid gap-3 sm:grid-cols-3">
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Kiadott, be nem váltott pont</div><div class="font-display text-xl font-extrabold">{{ overview.stats.outstanding_points }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Pontgyűjtő ügyfél</div><div class="font-display text-xl font-extrabold">{{ overview.stats.members }}</div></div>
      <div class="card !p-4"><div class="text-xs font-semibold text-muted">Beváltás e hónapban</div><div class="font-display text-xl font-extrabold">{{ overview.stats.redeemed_this_month }}</div></div>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-2">
      <form class="card" novalidate @submit.prevent="save">
        <h2 class="mb-3 mt-0 font-display text-xl font-bold">Beállítások</h2>
        <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
        <FormMessage :text="form.message.value" />
        <label class="mb-4 flex items-center gap-2 text-sm font-semibold">
          <input v-model="form.values.loyalty_enabled" type="checkbox" class="size-[18px] accent-brand" /> Hűségprogram bekapcsolva
        </label>
        <FormField label="Pont minden elköltött 1000 Ft után" for="per" :error="form.error('loyalty_points_per1000_huf')">
          <input id="per" v-model.number="form.values.loyalty_points_per_1000_huf" class="input" type="number" min="1" max="1000" />
        </FormField>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <FormField label="Jutalom ára (pont)" for="rp" :error="form.error('loyalty_reward_points')">
            <input id="rp" v-model.number="form.values.loyalty_reward_points" class="input" type="number" min="1" />
          </FormField>
          <FormField label="Kedvezmény értéke (Ft)" for="rv" :error="form.error('loyalty_reward_value_huf')">
            <input id="rv" v-model.number="form.values.loyalty_reward_value_huf" class="input" type="number" min="1" step="500" />
          </FormField>
        </div>
        <p class="mb-4 mt-0 text-sm text-muted">
          Példa: egy 10 000 Ft-os alkalom {{ Math.floor(10000 / 1000) * form.values.loyalty_points_per_1000_huf }} pontot ér;
          {{ form.values.loyalty_reward_points }} pontért {{ formatHuf(form.values.loyalty_reward_value_huf) }} kedvezmény jár.
        </p>
        <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
      </form>

      <div class="grid gap-5">
        <section class="card">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Ranglista</h2>
          <p v-if="overview.leaderboard.length === 0" class="text-sm text-muted">Még nincs pontgyűjtő ügyfél.</p>
          <ol v-else class="m-0 list-none p-0 text-sm">
            <li v-for="(r, i) in overview.leaderboard" :key="r.customer_id" class="flex items-center justify-between border-b border-line-soft py-2 last:border-0">
              <span><span class="mr-2 text-muted">{{ i + 1 }}.</span><RouterLink :to="`${base}/customers/${r.customer_id}`" class="font-semibold text-brand no-underline">{{ r.name }}</RouterLink></span>
              <span><b>{{ r.balance }}</b> <span class="text-muted">pont (összesen {{ r.earned }})</span></span>
            </li>
          </ol>
        </section>
        <section class="card">
          <h2 class="mb-3 mt-0 font-display text-xl font-bold">Legutóbbi mozgások</h2>
          <p v-if="overview.recent.length === 0" class="text-sm text-muted">Még nincs mozgás.</p>
          <ul v-else class="m-0 list-none p-0 text-sm">
            <li v-for="t in overview.recent" :key="t.id" class="flex justify-between gap-3 border-b border-line-soft py-2 last:border-0">
              <span>
                <RouterLink v-if="t.customer" :to="`${base}/customers/${t.customer.id}`" class="font-semibold text-brand no-underline">{{ t.customer.name }}</RouterLink>
                <span class="text-muted"> · {{ LOYALTY_REASON[t.reason] ?? t.reason }}{{ t.note ? ' · ' + t.note : '' }}</span>
              </span>
              <b :class="t.points < 0 ? 'text-danger' : 'text-ok'">{{ t.points > 0 ? '+' : '' }}{{ t.points }}</b>
            </li>
          </ul>
        </section>
      </div>
    </div>
  </template>
</template>
