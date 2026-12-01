<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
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
    <div class="mb-6 d-grid ga-3 cols-sm-3">
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Kiadott, be nem váltott pont</div><div class="font-display text-title-large font-weight-bold">{{ overview.stats.outstanding_points }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Pontgyűjtő ügyfél</div><div class="font-display text-title-large font-weight-bold">{{ overview.stats.members }}</div></v-card>
      <v-card class="pa-4"><div class="text-body-small font-weight-medium text-medium-emphasis">Beváltás e hónapban</div><div class="font-display text-title-large font-weight-bold">{{ overview.stats.redeemed_this_month }}</div></v-card>
    </div>

    <div class="d-grid align-start ga-5 cols-lg-2">
      <v-card tag="form" novalidate @submit.prevent="save" class="pa-6">
        <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Beállítások</h2>
        <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
        <FormMessage :text="form.message.value" />
        <v-checkbox v-model="form.values.loyalty_enabled" label="Hűségprogram bekapcsolva" class="mb-4 font-weight-medium" />
        <v-text-field type="number" label="Pont minden elköltött 1000 Ft után" :error-messages="form.error('loyalty_points_per1000_huf')" id="per" v-model.number="form.values.loyalty_points_per_1000_huf" min="1" max="1000" />
        <div class="d-grid gc-4 cols-sm-2">
          <v-text-field type="number" label="Jutalom ára (pont)" :error-messages="form.error('loyalty_reward_points')" id="rp" v-model.number="form.values.loyalty_reward_points" min="1" />
          <v-text-field type="number" label="Kedvezmény értéke (Ft)" :error-messages="form.error('loyalty_reward_value_huf')" id="rv" v-model.number="form.values.loyalty_reward_value_huf" min="1" step="500" />
        </div>
        <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">
          Példa: egy 10 000 Ft-os alkalom {{ Math.floor(10000 / 1000) * form.values.loyalty_points_per_1000_huf }} pontot ér;
          {{ form.values.loyalty_reward_points }} pontért {{ formatHuf(form.values.loyalty_reward_value_huf) }} kedvezmény jár.
        </p>
        <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
      </v-card>

      <div class="d-grid ga-5">
        <v-card tag="section" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Ranglista</h2>
          <p v-if="overview.leaderboard.length === 0" class="text-body-medium text-medium-emphasis">Még nincs pontgyűjtő ügyfél.</p>
          <ol v-else class="ma-0 list-none pa-0 text-body-medium">
            <li v-for="(r, i) in overview.leaderboard" :key="r.customer_id" class="d-flex align-center justify-space-between border-b bc-soft py-2 last-nb">
              <span><span class="me-2 text-medium-emphasis">{{ i + 1 }}.</span><RouterLink :to="`${base}/customers/${r.customer_id}`" class="font-weight-medium text-primary text-decoration-none">{{ r.name }}</RouterLink></span>
              <span><b>{{ r.balance }}</b> <span class="text-medium-emphasis">pont (összesen {{ r.earned }})</span></span>
            </li>
          </ol>
        </v-card>
        <v-card tag="section" class="pa-6">
          <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Legutóbbi mozgások</h2>
          <p v-if="overview.recent.length === 0" class="text-body-medium text-medium-emphasis">Még nincs mozgás.</p>
          <ul v-else class="ma-0 list-none pa-0 text-body-medium">
            <li v-for="t in overview.recent" :key="t.id" class="d-flex justify-space-between ga-3 border-b bc-soft py-2 last-nb">
              <span>
                <RouterLink v-if="t.customer" :to="`${base}/customers/${t.customer.id}`" class="font-weight-medium text-primary text-decoration-none">{{ t.customer.name }}</RouterLink>
                <span class="text-medium-emphasis"> · {{ LOYALTY_REASON[t.reason] ?? t.reason }}{{ t.note ? ' · ' + t.note : '' }}</span>
              </span>
              <b :class="t.points < 0 ? 'text-error' : 'text-success'">{{ t.points > 0 ? '+' : '' }}{{ t.points }}</b>
            </li>
          </ul>
        </v-card>
      </div>
    </div>
  </template>
</template>
