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

  <section v-if="view" class="card mx-auto max-w-[560px] text-center">
    <template v-if="view.already_submitted">
      <h1 class="mt-0 font-display text-[28px] font-extrabold">Köszönjük az értékelést! 🙏</h1>
      <p class="text-muted">{{ view.business_name }} · {{ view.service_name }}</p>
      <p class="text-3xl text-warn" aria-label="Értékelés">{{ '★'.repeat(view.rating ?? 0) }}<span class="text-line">{{ '★'.repeat(5 - (view.rating ?? 0)) }}</span></p>
      <p v-if="(view.rating ?? 0) >= 4 && view.google_review_url" class="mb-0">
        Örülnénk, ha a Google-ön is megosztanád:
        <a :href="view.google_review_url" target="_blank" rel="noopener" class="btn-primary mt-3 no-underline">Értékelés a Google-ön</a>
      </p>
    </template>

    <form v-else novalidate @submit.prevent="submit">
      <h1 class="mt-0 font-display text-[28px] font-extrabold">Milyen volt?</h1>
      <p class="text-muted">{{ view.business_name }} · {{ view.service_name }}{{ view.appointment_date ? ' · ' + view.appointment_date.slice(0, 10) : '' }}</p>
      <FormMessage :text="form.message.value || form.error('rating')" />
      <div class="mb-5 flex justify-center gap-2" role="radiogroup" aria-label="Értékelés">
        <button
          v-for="n in 5"
          :key="n"
          type="button"
          role="radio"
          :aria-checked="rating === n"
          :aria-label="`${n} csillag`"
          class="size-14 cursor-pointer rounded-xl border-0 text-3xl"
          :class="n <= rating ? 'bg-warn-soft text-warn' : 'bg-brand-soft text-muted'"
          @click="rating = n"
        >
          ★
        </button>
      </div>
      <div v-if="rating > 0 && rating <= 3" class="mb-5 text-left">
        <label class="label" for="feedback">Mit tehetnénk jobbá? <span class="font-normal text-muted">(csak a vállalkozó látja)</span></label>
        <textarea id="feedback" v-model="form.values.feedback" class="input !h-28 py-3" />
        <p v-if="form.error('feedback')" class="mt-1 text-[13px] font-semibold text-danger" role="alert">{{ form.error('feedback') }}</p>
      </div>
      <button type="submit" class="btn-primary" :disabled="rating === 0 || form.busy.value">Értékelés elküldése</button>
    </form>
  </section>
</template>
