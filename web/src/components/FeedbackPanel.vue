<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { FEEDBACK_STATUS_LABEL, type Feedback } from '@/types/admin'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

/** Hiba- és igénybejelentés a felhasználónak (vállalkozó / munkatárs): új bejelentés + a korábbiak és a rájuk adott válaszok. */
const route = useRoute()
const reports = ref<Feedback[]>([])
const sent = ref(false)
const form = useForm({ type: 'bug', subject: '', message: '' })

const load = async () => (reports.value = await api<Feedback[]>('/me/feedback'))
onMounted(load)

async function send() {
  sent.value = false
  const v = form.values
  const ok = await form.submit(async () => {
    await api('/me/feedback', { method: 'POST', json: { type: v.type, subject: v.subject, message: v.message, page_url: route.fullPath } })
  })
  if (ok) {
    sent.value = true
    Object.assign(form.values, { subject: '', message: '' })
    await load()
  }
}

const stamp = (iso: string | null) => (iso ? iso.slice(0, 10) : '')
</script>

<template>
  <PageHeader title="Hiba- és igénybejelentés" subtitle="Hibát találtál, vagy hiányzik egy funkció? Írd meg nekünk." />

  <v-card tag="form" novalidate @submit.prevent="send" class="mb-5 mw-760 pa-6">
    <FormMessage v-if="sent" text="Köszönjük, megkaptuk a bejelentésedet." tone="ok" />
    <FormMessage :text="form.message.value" />
    <v-select label="Mi a bejelentés?" :error-messages="form.error('type')" id="type" :items="[{ title: 'Hiba', value: 'bug' }, { title: 'Új funkció / igény', value: 'feature' }]" v-model="form.values.type" />
    <v-text-field label="Tárgy" :error-messages="form.error('subject')" id="subject" v-model="form.values.subject" maxlength="150" />
    <v-textarea label="Leírás" :error-messages="form.error('message')" id="message" v-model="form.values.message" rows="5" maxlength="3000" />
    <v-btn color="primary" type="submit" :disabled="form.busy.value">Küldés</v-btn>
  </v-card>

  <v-card tag="section" v-if="reports.length" class="mw-760 pa-6">
    <h2 class="mb-3 mt-0 font-display text-title-large font-weight-bold">Korábbi bejelentéseid</h2>
    <ul class="ma-0 list-none pa-0">
      <li v-for="r in reports" :key="r.id" class="border-b bc-soft py-3 last-nb">
        <div class="d-flex flex-wrap align-center justify-space-between ga-2">
          <b>{{ r.subject }}</b>
          <span class="rounded-pill bg-brand-soft px-3 py-1 text-body-small font-weight-bold text-primary">{{ FEEDBACK_STATUS_LABEL[r.status] }}</span>
        </div>
        <div class="text-body-medium text-medium-emphasis">{{ r.type === 'bug' ? 'Hiba' : 'Igény' }} · {{ stamp(r.created_at) }}</div>
        <p v-if="r.admin_response" class="mb-0 mt-2 rounded-lg bg-success-soft px-4 py-3 text-body-medium"><b>Válasz:</b> {{ r.admin_response }}</p>
      </li>
    </ul>
  </v-card>
</template>
