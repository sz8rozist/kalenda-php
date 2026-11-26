<script setup lang="ts">
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { ref } from 'vue'

const props = defineProps<{ slug: string; serviceId: number; staffId: number | null; date: string }>()

const form = useForm({ customer_name: '', customer_email: '', customer_phone: '' })
const done = ref('')

async function submit() {
  const v = form.values
  const ok = await form.submit(async () => {
    const res = await api<{ message: string }>(`/public/businesses/${props.slug}/waitlist`, {
      method: 'POST',
      json: { service_id: props.serviceId, staff_id: props.staffId, preferred_date: props.date, customer_name: v.customer_name, customer_email: v.customer_email, customer_phone: v.customer_phone || null },
    })
    done.value = res.message
  })
  if (!ok) done.value = ''
}
</script>

<template>
  <form class="card mt-4 !p-5" novalidate @submit.prevent="submit">
    <h4 class="mb-1 mt-0 font-display text-lg font-bold">Értesítést kérek, ha felszabadul egy időpont</h4>
    <p class="mb-4 mt-0 text-sm text-muted">Feliratkozol a várólistára erre a napra – lemondás esetén e-mailben elsőként értesítünk.</p>
    <FormMessage v-if="done" tone="ok" :text="done" />
    <template v-else>
      <FormMessage :text="form.message.value" />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <FormField label="Neved" for="wl-name" :error="form.error('customer_name')"><input id="wl-name" v-model="form.values.customer_name" class="input" autocomplete="name" /></FormField>
        <FormField label="E-mail címed" for="wl-email" :error="form.error('customer_email')"><input id="wl-email" v-model="form.values.customer_email" class="input" type="email" autocomplete="email" /></FormField>
      </div>
      <FormField label="Telefonszám" for="wl-phone" :error="form.error('customer_phone')" hint="opcionális"><input id="wl-phone" v-model="form.values.customer_phone" class="input" type="tel" /></FormField>
      <FormMessage :text="form.error('service_id') || form.error('staff_id') || form.error('preferred_date')" />
      <button type="submit" class="btn-primary" :disabled="form.busy.value">Feliratkozás a várólistára</button>
    </template>
  </form>
</template>
