<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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

  <form class="card mb-5 max-w-[760px]" novalidate @submit.prevent="send">
    <FormMessage v-if="sent" text="Köszönjük, megkaptuk a bejelentésedet." tone="ok" />
    <FormMessage :text="form.message.value" />
    <FormField label="Mi a bejelentés?" for="type" :error="form.error('type')">
      <select id="type" v-model="form.values.type" class="input"><option value="bug">Hiba</option><option value="feature">Új funkció / igény</option></select>
    </FormField>
    <FormField label="Tárgy" for="subject" :error="form.error('subject')"><input id="subject" v-model="form.values.subject" class="input" maxlength="150" /></FormField>
    <FormField label="Leírás" for="message" :error="form.error('message')"><textarea id="message" v-model="form.values.message" class="input" rows="5" maxlength="3000" /></FormField>
    <button type="submit" class="btn-primary" :disabled="form.busy.value">Küldés</button>
  </form>

  <section v-if="reports.length" class="card max-w-[760px]">
    <h2 class="mb-3 mt-0 font-display text-xl font-bold">Korábbi bejelentéseid</h2>
    <ul class="m-0 list-none p-0">
      <li v-for="r in reports" :key="r.id" class="border-b border-line-soft py-3 last:border-0">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <b>{{ r.subject }}</b>
          <span class="rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-bold text-brand">{{ FEEDBACK_STATUS_LABEL[r.status] }}</span>
        </div>
        <div class="text-sm text-muted">{{ r.type === 'bug' ? 'Hiba' : 'Igény' }} · {{ stamp(r.created_at) }}</div>
        <p v-if="r.admin_response" class="mb-0 mt-2 rounded-xl bg-ok-soft px-3.5 py-2.5 text-sm"><b>Válasz:</b> {{ r.admin_response }}</p>
      </li>
    </ul>
  </section>
</template>
