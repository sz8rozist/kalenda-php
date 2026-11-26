<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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
  <h1 class="m-0 font-display text-[28px] font-extrabold">Lemondási szabályok</h1>
  <p class="mb-5 mt-1 text-muted">Az ügyfelek ezt látják foglaláskor és a lemondó oldalon.</p>

  <form class="card max-w-[640px]" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A lemondási szabályok mentve." />
    <FormMessage :text="form.message.value" />

    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Lemondás és módosítás</h2>
    <FormField label="Díjmentes lemondás ennyi órával a kezdés előtt" for="deadline" :error="form.error('cancellation_deadline_hours')" hint="0 = a kezdésig bármikor lemondható (legfeljebb 168 óra).">
      <input id="deadline" v-model.number="form.values.cancellation_deadline_hours" class="input" type="number" min="0" max="168" />
    </FormField>

    <label class="mb-4 flex items-start gap-2.5 text-sm">
      <input v-model="form.values.allow_customer_reschedule" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
      <span><b>Az ügyfél maga is módosíthatja az időpontját</b><br /><span class="text-muted">A foglalás-kezelő linken át, a lemondási határidőn belül.</span></span>
    </label>

    <p class="mb-5 rounded-xl bg-brand-soft px-3.5 py-3 text-sm text-ink-2">Előnézet: „{{ preview }}”</p>

    <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
  </form>
</template>
