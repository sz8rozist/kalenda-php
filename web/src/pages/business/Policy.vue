<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import type { Business } from '@/types/business'
import { computed, ref } from 'vue'

const store = useBusinessStore()
const b = store.current!

const form = useForm({
  cancellation_deadline_hours: b.policy.cancellation_deadline_hours,
  allow_customer_reschedule: b.policy.allow_customer_reschedule,
})
const saved = ref(false)

// A kikapcsolt no-show védelem esetén nincs mit mutatni; a küszöb a "Előleg / online fizetés" oldalon áll majd (5. fázis).
const preview = computed(() =>
  form.values.cancellation_deadline_hours === 0
    ? 'Az ügyfél a kezdésig díjmentesen lemondhat.'
    : `Díjmentes lemondás a kezdés előtt legalább ${form.values.cancellation_deadline_hours} órával.`,
)

async function save() {
  saved.value = false
  const ok = await form.submit(async () => {
    // A no_show_threshold elhagyva = változatlan (a lemondási űrlap csak az első két mezőt küldi).
    store.set(await api<Business>(`/businesses/${b.id}/policy`, { method: 'PUT', json: { ...form.values } }))
  })
  saved.value = ok
}
</script>

<template>
  <h1 class="ma-0 font-display fs-28 font-weight-bold">Lemondási szabályok</h1>
  <p class="mb-5 mt-1 text-medium-emphasis">Az ügyfelek ezt látják foglaláskor és a lemondó oldalon.</p>

  <v-card tag="form" novalidate @submit.prevent="save" class="mw-640 pa-6">
    <FormMessage v-if="saved" tone="ok" text="A lemondási szabályok mentve." />
    <FormMessage :text="form.message.value" />

    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Lemondás és módosítás</h2>
    <v-text-field type="number" label="Díjmentes lemondás ennyi órával a kezdés előtt" :error-messages="form.error('cancellation_deadline_hours')" hint="0 = a kezdésig bármikor lemondható (legfeljebb 168 óra)." persistent-hint id="deadline" v-model.number="form.values.cancellation_deadline_hours" min="0" max="168" />

    <v-checkbox v-model="form.values.allow_customer_reschedule" class="mb-4"><template #label><span><b>Az ügyfél maga is módosíthatja az időpontját</b><br /><span class="text-medium-emphasis">A foglalás-kezelő linken át, a lemondási határidőn belül.</span></span></template></v-checkbox>

    <p class="mb-5 rounded-lg bg-brand-soft px-4 py-3 text-body-medium text-medium-emphasis">Előnézet: „{{ preview }}”</p>

    <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
  </v-card>
</template>
