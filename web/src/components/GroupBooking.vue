<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import PassCodeField from '@/components/PassCodeField.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { embedHost } from '@/lib/embed'
import { dateOf, parseISO, timeOf } from '@/lib/dates'
import { formatHuf } from '@/types/offering'
import type { PublicBooked, PublicGroupSession } from '@/types/public'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

/** Csoportos alkalmak a nyilvános foglalási oldalon: lista, majd jelentkezés a kiválasztott alkalomra. */
const props = defineProps<{ slug: string }>()
const router = useRouter()

const sessions = ref<PublicGroupSession[]>([])
const loading = ref(true)
const chosenId = ref<number | null>(null)
const accepted = ref(false)
const passCode = ref('')
const passCovered = ref(false)
const marketing = ref(false)
const termsError = ref('')
const form = useForm({ customer_name: '', customer_email: '', customer_phone: '', notes: '' })

onMounted(async () => {
  try {
    sessions.value = await api<PublicGroupSession[]>(`/public/businesses/${props.slug}/group-sessions`)
  } finally {
    loading.value = false
  }
})

const chosen = computed(() => sessions.value.find((s) => s.id === chosenId.value))
const day = (iso: string) => parseISO(dateOf(iso)).toLocaleDateString('hu-HU', { month: 'long', day: 'numeric', weekday: 'long' })

// Napok szerint csoportosítva.
const grouped = computed(() => {
  const map = new Map<string, PublicGroupSession[]>()
  for (const s of sessions.value) {
    const key = dateOf(s.starts_at)
    map.set(key, [...(map.get(key) ?? []), s])
  }
  return [...map.entries()]
})

async function submit() {
  termsError.value = accepted.value ? '' : 'A jelentkezéshez fogadd el az adatkezelési tájékoztatót.'
  if (termsError.value || !chosen.value) return
  const v = form.values
  let booked: PublicBooked | undefined
  const ok = await form.submit(async () => {
    booked = await api<PublicBooked>(`/public/businesses/${props.slug}/group-sessions/${chosen.value!.id}/bookings`, {
      method: 'POST',
      json: { customer_name: v.customer_name, customer_email: v.customer_email, customer_phone: v.customer_phone || null, notes: v.notes || null, pass_code: passCode.value.trim() || null, marketing_consent: marketing.value, embed_host: embedHost() },
    })
  })
  if (!ok || !booked) return
  if (booked.checkout_url) window.location.href = booked.checkout_url
  else await router.push(`/booking/${props.slug}/confirmation/${booked.manage_token}`)
}
</script>

<template>
  <LoadingSpinner v-if="loading" />

  <section v-else-if="!chosen">
    <h2 class="mb-3 mt-0 font-display text-2xl font-bold">Csoportos alkalmak</h2>
    <p v-if="sessions.length === 0" class="card text-muted">Jelenleg nincs meghirdetett alkalom.</p>
    <div v-for="[date, list] in grouped" :key="date" class="mb-5">
      <h3 class="label capitalize">{{ day(list[0]!.starts_at) }}</h3>
      <ul class="m-0 grid list-none gap-3 p-0">
        <li v-for="g in list" :key="g.id">
          <button
            type="button"
            class="card flex w-full cursor-pointer items-center justify-between gap-4 !p-4 text-left hover:border-brand disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="g.full"
            @click="chosenId = g.id"
          >
            <span class="flex items-center gap-3">
              <span class="h-10 w-1.5 shrink-0 rounded-full" :style="{ background: g.service.color }" />
              <span>
                <b class="block">{{ g.service.name }}</b>
                <span class="block text-sm text-muted">{{ timeOf(g.starts_at) }}–{{ timeOf(g.ends_at) }}{{ g.staff_name ? ' · ' + g.staff_name : '' }}</span>
                <span v-if="g.deposit_label" class="block text-xs font-semibold text-warn">{{ g.deposit_label }}</span>
              </span>
            </span>
            <span class="shrink-0 text-right text-sm">
              <b>{{ formatHuf(g.price_huf) }}</b><br />
              <span :class="g.full ? 'font-semibold text-danger' : 'text-muted'">{{ g.full ? 'Betelt' : g.places_left + ' szabad hely' }}</span>
            </span>
          </button>
        </li>
      </ul>
    </div>
  </section>

  <form v-else novalidate @submit.prevent="submit">
    <h2 class="mb-4 mt-0 font-display text-2xl font-bold">Jelentkezés</h2>
    <div class="card mb-5 !p-4 text-sm">
      <b>{{ chosen.service.name }}</b><br />
      {{ day(chosen.starts_at) }}, {{ timeOf(chosen.starts_at) }}–{{ timeOf(chosen.ends_at) }}{{ chosen.staff_name ? ' · ' + chosen.staff_name : '' }} · <b>{{ formatHuf(chosen.price_huf) }}</b>
      <p v-if="chosen.service.description" class="mb-0 mt-2 text-muted">{{ chosen.service.description }}</p>
      <p v-if="chosen.notes" class="mb-0 mt-2 text-muted">{{ chosen.notes }}</p>
    </div>

    <FormMessage :text="form.message.value || form.error('group_session')" />
    <FormMessage v-if="chosen.requires_payment && !passCovered" :text="`Ehhez az alkalomhoz előleg szükséges (${chosen.deposit_label}).`" />

    <div class="card">
      <FormField label="Neved" for="gname" :error="form.error('customer_name')"><input id="gname" v-model="form.values.customer_name" class="input" autocomplete="name" /></FormField>
      <FormField label="E-mail címed" for="gemail" :error="form.error('customer_email')" hint="Ide küldjük a visszaigazolást.">
        <input id="gemail" v-model="form.values.customer_email" class="input" type="email" autocomplete="email" />
      </FormField>
      <FormField label="Telefonszámod" for="gphone" :error="form.error('customer_phone')" hint="opcionális"><input id="gphone" v-model="form.values.customer_phone" class="input" type="tel" autocomplete="tel" /></FormField>
      <FormField label="Megjegyzés" for="gnotes" :error="form.error('notes')" hint="opcionális"><textarea id="gnotes" v-model="form.values.notes" class="input !h-20 py-3" /></FormField>

      <PassCodeField v-model="passCode" v-model:covered="passCovered" :slug="slug" :service-id="chosen.service.id" :error="form.error('pass_code')" />
      <label class="mb-3 flex items-start gap-2 text-sm">
        <input v-model="marketing" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
        <span>Kérek e-mailt az ajánlatokról és akciókról (bármikor leiratkozhatsz).</span>
      </label>
      <label class="mb-1 flex items-start gap-2 text-sm">
        <input v-model="accepted" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
        <span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-semibold text-brand">adatkezelési tájékoztatót</a>.</span>
      </label>
      <p v-if="termsError" class="mb-3 text-[13px] font-semibold text-danger" role="alert">{{ termsError }}</p>

      <div class="mt-4 flex gap-3">
        <button type="button" class="btn-ghost" @click="chosenId = null">← Vissza</button>
        <button type="submit" class="btn-primary flex-1" :disabled="form.busy.value">{{ form.busy.value ? 'Jelentkezés…' : 'Jelentkezés megerősítése' }}</button>
      </div>
    </div>
  </form>
</template>
