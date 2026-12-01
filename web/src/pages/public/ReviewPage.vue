<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api, ApiError } from '@/lib/api'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface ReviewView {
  business_name: string | null
  service_name: string | null
  appointment_date: string | null
  already_submitted: boolean
  rating: number | null
  google_review_url: string | null
}

/** Értékelés a levélben kapott linkről: a csillagra kattintás (?r=n) előtölti az értékelést. */
const route = useRoute()
const token = route.params.token as string
const view = ref<ReviewView | null>(null)
const loadError = ref('')
const rating = ref(Number(route.query.r) >= 1 && Number(route.query.r) <= 5 ? Number(route.query.r) : 0)
const form = useForm({ feedback: '' })

onMounted(async () => {
  try {
    view.value = await api<ReviewView>(`/public/reviews/${token}`)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.message : 'Az értékelés nem található.'
  }
})

async function submit() {
  await form.submit(async () => {
    view.value = await api<ReviewView>(`/public/reviews/${token}`, { method: 'POST', json: { rating: rating.value, feedback: rating.value <= 3 ? form.values.feedback || null : null } })
  })
}
</script>

<template>
  <FormMessage :text="loadError" />
  <LoadingSpinner v-if="!view && !loadError" />

  <v-card tag="section" v-if="view" class="mx-auto mw-560 text-center pa-6">
    <template v-if="view.already_submitted">
      <h1 class="mt-0 font-display fs-28 font-weight-bold">Köszönjük az értékelést! 🙏</h1>
      <p class="text-medium-emphasis">{{ view.business_name }} · {{ view.service_name }}</p>
      <p class="text-headline-medium text-warning" aria-label="Értékelés">{{ '★'.repeat(view.rating ?? 0) }}<span class="text-line">{{ '★'.repeat(5 - (view.rating ?? 0)) }}</span></p>
      <p v-if="(view.rating ?? 0) >= 4 && view.google_review_url" class="mb-0">
        Örülnénk, ha a Google-ön is megosztanád:
        <v-btn color="primary" :href="view.google_review_url" target="_blank" rel="noopener" class="mt-3">Értékelés a Google-ön</v-btn>
      </p>
    </template>

    <form v-else novalidate @submit.prevent="submit">
      <h1 class="mt-0 font-display fs-28 font-weight-bold">Milyen volt?</h1>
      <p class="text-medium-emphasis">{{ view.business_name }} · {{ view.service_name }}{{ view.appointment_date ? ' · ' + view.appointment_date.slice(0, 10) : '' }}</p>
      <FormMessage :text="form.message.value || form.error('rating')" />
      <div class="mb-5 d-flex justify-center ga-2" role="radiogroup" aria-label="Értékelés">
        <button
          v-for="n in 5"
          :key="n"
          type="button"
          role="radio"
          :aria-checked="rating === n"
          :aria-label="`${n} csillag`"
          class="sz-56 cursor-pointer rounded-lg border-0 text-headline-medium"
          :class="n <= rating ? 'bg-warn-soft text-warning' : 'bg-brand-soft text-medium-emphasis'"
          @click="rating = n"
        >
          ★
        </button>
      </div>
      <div v-if="rating > 0 && rating <= 3" class="mb-5 text-left">
        <label class="label" for="feedback">Mit tehetnénk jobbá? <span class="font-weight-regular text-medium-emphasis">(csak a vállalkozó látja)</span></label>
        <v-textarea density="compact" id="feedback" v-model="form.values.feedback" class="h-28 py-3 mt-0" />
        <p v-if="form.error('feedback')" class="mt-1 fs-13 font-weight-medium text-error" role="alert">{{ form.error('feedback') }}</p>
      </div>
      <v-btn color="primary" type="submit" :disabled="rating === 0 || form.busy.value">Értékelés elküldése</v-btn>
    </form>
  </v-card>
</template>
