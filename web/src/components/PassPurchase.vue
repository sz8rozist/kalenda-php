<script setup lang="ts">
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
    <h2 class="mb-3 mt-0 font-display text-headline-small font-weight-bold">Bérletek és utalványok</h2>
    <ul class="ma-0 d-grid list-none ga-3 pa-0">
      <li v-for="t in passTypes" :key="t.id">
        <v-card tag="button" type="button" @click="chosen = t" class="d-flex w-100 cursor-pointer align-center justify-space-between ga-4 pa-4 text-left">
          <span>
            <b class="d-block">{{ t.kind === 'voucher' ? '🎁 ' : '🎫 ' }}{{ t.name }}</b>
            <span class="d-block text-body-medium text-medium-emphasis">{{ detail(t) }} · {{ t.validity_days }} napig érvényes</span>
          </span>
          <b class="flex-shrink-0">{{ formatHuf(t.price_huf) }}</b>
        </v-card>
      </li>
    </ul>
  </section>

  <form v-else novalidate @submit.prevent="buy">
    <h2 class="mb-4 mt-0 font-display text-headline-small font-weight-bold">{{ chosen.name }}</h2>
    <p class="mb-4 mt-0 text-medium-emphasis">{{ detail(chosen) }} · <b >{{ formatHuf(chosen.price_huf) }}</b></p>
    <FormMessage :text="form.message.value" />
    <v-card class="pa-6">
      <v-text-field type="email" label="E-mail címed" :error-messages="form.error('email')" hint="Ide küldjük a beváltó kódot." persistent-hint id="pe" v-model="form.values.email" autocomplete="email" />
      <v-checkbox v-model="gift" label="Ajándékba veszem" class="mb-4" />
      <template v-if="gift">
        <div class="d-grid gc-4 cols-sm-2">
          <v-text-field label="Megajándékozott neve" :error-messages="form.error('recipient_name')" id="rn" v-model="form.values.recipient_name" />
          <v-text-field type="email" label="Megajándékozott e-mail" :error-messages="form.error('recipient_email')" hint="Ide is megy egy levél a kóddal." persistent-hint id="re" v-model="form.values.recipient_email" />
          <v-text-field label="A te neved" :error-messages="form.error('sender_name')" id="sn" v-model="form.values.sender_name" />
          <v-text-field label="Üzenet" :error-messages="form.error('gift_message')" id="gm" v-model="form.values.gift_message" />
        </div>
      </template>
      <v-checkbox v-model="accepted" class="mb-1"><template #label><span>Elfogadom az <a href="/adatkezeles" target="_blank" class="font-weight-medium text-primary">adatkezelési tájékoztatót</a>.</span></template></v-checkbox>
      <p v-if="termsError" class="mb-3 fs-13 font-weight-medium text-error" role="alert">{{ termsError }}</p>
      <div class="mt-4 d-flex ga-3">
        <v-btn variant="outlined" type="button" @click="chosen = null">← Vissza</v-btn>
        <v-btn color="primary" type="submit" :disabled="form.busy.value" class="flex-grow-1">{{ form.busy.value ? 'Átirányítás…' : 'Fizetés kártyával' }}</v-btn>
      </div>
    </v-card>
  </form>
</template>
