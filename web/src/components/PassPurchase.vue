<script setup lang="ts">
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { formatHuf } from '@/types/offering'
import type { PublicPassType } from '@/types/public'
import { ref } from 'vue'

/** Bérlet / ajándékutalvány online vásárlása: választás → adatok (ajándéknál a megajándékozott is) → Stripe Checkout. */
const props = defineProps<{ slug: string; passTypes: PublicPassType[] }>()

const chosen = ref<PublicPassType | null>(null)
const gift = ref(false)
const accepted = ref(false)
const termsError = ref('')
const form = useForm({ email: '', recipient_name: '', recipient_email: '', sender_name: '', gift_message: '' })

async function buy() {
  termsError.value = accepted.value ? '' : 'A vásárláshoz fogadd el az adatkezelési tájékoztatót.'
  if (termsError.value || !chosen.value) return
  const v = form.values
  let url = ''
  const ok = await form.submit(async () => {
    const res = await api<{ url: string }>(`/public/businesses/${props.slug}/passes/checkout`, {
      method: 'POST',
      json: {
        pass_type_id: chosen.value!.id, email: v.email,
        recipient_name: gift.value ? v.recipient_name || null : null, recipient_email: gift.value ? v.recipient_email || null : null,
        sender_name: gift.value ? v.sender_name || null : null, gift_message: gift.value ? v.gift_message || null : null,
      },
    })
    url = res.url
  })
  if (ok && url) window.location.href = url
}

const detail = (t: PublicPassType) => (t.kind === 'pass' ? `${t.sessions_count} alkalom${t.service_name ? ' · ' + t.service_name : ''}` : `${formatHuf(t.value_huf)} értékben`)
</script>

<template>
  <section v-if="!chosen">
    <h2 class="mb-3 mt-0 font-display text-2xl font-bold">Bérletek és utalványok</h2>
    <ul class="m-0 grid list-none gap-3 p-0">
      <li v-for="t in passTypes" :key="t.id">
        <button type="button" class="card flex w-full cursor-pointer items-center justify-between gap-4 !p-4 text-left hover:border-brand" @click="chosen = t">
          <span>
            <b class="block">{{ t.kind === 'voucher' ? '🎁 ' : '🎫 ' }}{{ t.name }}</b>
            <span class="block text-sm text-muted">{{ detail(t) }} · {{ t.validity_days }} napig érvényes</span>
          </span>
          <b class="shrink-0">{{ formatHuf(t.price_huf) }}</b>
        </button>
      </li>
    </ul>
  </section>

  <form v-else novalidate @submit.prevent="buy">
    <h2 class="mb-4 mt-0 font-display text-2xl font-bold">{{ chosen.name }}</h2>
    <p class="mb-4 mt-0 text-muted">{{ detail(chosen) }} · <b class="text-ink">{{ formatHuf(chosen.price_huf) }}</b></p>
    <FormMessage :text="form.message.value" />
    <div class="card">
      <FormField label="E-mail címed" for="pe" :error="form.error('email')" hint="Ide küldjük a beváltó kódot."><input id="pe" v-model="form.values.email" class="input" type="email" autocomplete="email" /></FormField>
      <label class="mb-4 flex items-center gap-2 text-sm"><input v-model="gift" type="checkbox" class="size-[18px] accent-brand" /> Ajándékba veszem</label>
      <template v-if="gift">
        <div class="grid gap-x-4 sm:grid-cols-2">
          <FormField label="Megajándékozott neve" for="rn" :error="form.error('recipient_name')"><input id="rn" v-model="form.values.recipient_name" class="input" /></FormField>
          <FormField label="Megajándékozott e-mail" for="re" :error="form.error('recipient_email')" hint="Ide is megy egy levél a kóddal."><input id="re" v-model="form.values.recipient_email" class="input" type="email" /></FormField>
          <FormField label="A te neved" for="sn" :error="form.error('sender_name')"><input id="sn" v-model="form.values.sender_name" class="input" /></FormField>
          <FormField label="Üzenet" for="gm" :error="form.error('gift_message')"><input id="gm" v-model="form.values.gift_message" class="input" /></FormField>
        </div>
      </template>
      <label class="mb-1 flex items-start gap-2 text-sm">
        <input v-model="accepted" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-brand" />
        <span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-semibold text-brand">adatkezelési tájékoztatót</a>.</span>
      </label>
      <p v-if="termsError" class="mb-3 text-[13px] font-semibold text-danger" role="alert">{{ termsError }}</p>
      <div class="mt-4 flex gap-3">
        <button type="button" class="btn-ghost" @click="chosen = null">← Vissza</button>
        <button type="submit" class="btn-primary flex-1" :disabled="form.busy.value">{{ form.busy.value ? 'Átirányítás…' : 'Fizetés kártyával' }}</button>
      </div>
    </div>
  </form>
</template>
