<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormMessage from '@/components/FormMessage.vue'
import { api, ApiError } from '@/lib/api'
import { formatHuf } from '@/types/offering'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

interface PassView {
  paid: boolean
  pass: {
    code: string
    name: string | null
    kind: 'pass' | 'voucher' | null
    service: string | null
    sessions_remaining: number | null
    balance_huf: number | null
    expires_at: string | null
    recipient_name: string | null
    sender_name: string | null
    gift_message: string | null
  } | null
  business: { name: string | null; slug: string | null; address: string | null; city: string | null; phone: string | null }
}

/** Bérlet / utalvány megtekintése és nyomtatása a kitalálhatatlan uuid-dal. */
const route = useRoute()
const view = ref<PassView | null>(null)
const error = ref('')
const print = () => window.print()

onMounted(async () => {
  try {
    view.value = await api<PassView>(`/public/passes/${route.params.uuid}`)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Az utalvány nem található.'
  }
})
</script>

<template>
  <FormMessage :text="error" />
  <LoadingSpinner v-if="!view && !error" />
  <section v-if="view" class="card mx-auto max-w-[520px] text-center">
    <template v-if="view.pass">
      <p class="m-0 text-sm font-semibold text-muted">{{ view.business.name }}</p>
      <h1 class="mb-1 mt-1 font-display text-[26px] font-extrabold">{{ view.pass.kind === 'voucher' ? '🎁 Ajándékutalvány' : '🎫 Bérlet' }}</h1>
      <p class="mt-0 text-muted">{{ view.pass.name }}</p>

      <p v-if="view.pass.recipient_name" class="mb-1">Neki: <b>{{ view.pass.recipient_name }}</b></p>
      <p v-if="view.pass.sender_name" class="mt-0">Tőle: <b>{{ view.pass.sender_name }}</b></p>
      <p v-if="view.pass.gift_message" class="rounded-xl bg-surface-2 px-4 py-3 italic">„{{ view.pass.gift_message }}”</p>

      <div class="my-5 rounded-2xl border-2 border-dashed border-brand bg-brand-soft/40 px-4 py-6">
        <div class="font-display text-[32px] font-extrabold tracking-[3px] text-brand">{{ view.pass.code }}</div>
        <div class="mt-2 text-sm text-ink-2">
          <template v-if="view.pass.kind === 'voucher'">{{ formatHuf(view.pass.balance_huf) }} egyenleg</template>
          <template v-else>{{ view.pass.sessions_remaining }} alkalom hátra{{ view.pass.service ? ' · ' + view.pass.service : '' }}</template>
          <template v-if="view.pass.expires_at"> · érvényes {{ view.pass.expires_at }}-ig</template>
        </div>
      </div>

      <p class="text-sm text-muted">Beváltás: foglaláskor add meg a kódot a „Van bérleted vagy utalványod?” mezőben.</p>
      <p v-if="view.business.address || view.business.phone" class="text-sm text-muted">{{ [view.business.address, view.business.city, view.business.phone].filter(Boolean).join(' · ') }}</p>
      <div class="flex justify-center gap-3 print:hidden">
        <RouterLink v-if="view.business.slug" :to="`/booking/${view.business.slug}`" class="btn-primary no-underline">Időpontfoglalás</RouterLink>
        <button type="button" class="btn-ghost" @click="print()">Nyomtatás</button>
      </div>
    </template>
    <template v-else>
      <h1 class="mt-0 font-display text-[26px] font-extrabold">A fizetés még feldolgozás alatt</h1>
      <p class="text-muted">A kód a sikeres fizetés után jelenik meg ezen az oldalon (és e-mailben is megkapod).</p>
    </template>
  </section>
</template>
