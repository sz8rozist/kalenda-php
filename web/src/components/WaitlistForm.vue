<script setup lang="ts">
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
  <v-card tag="form" novalidate @submit.prevent="submit" class="mt-4 pa-5">
    <h4 class="mb-1 mt-0 font-display text-title-medium font-weight-bold">Értesítést kérek, ha felszabadul egy időpont</h4>
    <p class="mb-4 mt-0 text-body-medium text-medium-emphasis">Feliratkozol a várólistára erre a napra – lemondás esetén e-mailben elsőként értesítünk.</p>
    <FormMessage v-if="done" tone="ok" :text="done" />
    <template v-else>
      <FormMessage :text="form.message.value" />
      <div class="d-grid gc-4 cols-sm-2">
        <v-text-field label="Neved" :error-messages="form.error('customer_name')" id="wl-name" v-model="form.values.customer_name" autocomplete="name" />
        <v-text-field type="email" label="E-mail címed" :error-messages="form.error('customer_email')" id="wl-email" v-model="form.values.customer_email" autocomplete="email" />
      </div>
      <v-text-field type="tel" label="Telefonszám" :error-messages="form.error('customer_phone')" hint="opcionális" persistent-hint id="wl-phone" v-model="form.values.customer_phone" />
      <FormMessage :text="form.error('service_id') || form.error('staff_id') || form.error('preferred_date')" />
      <v-btn color="primary" type="submit" :disabled="form.busy.value">Feliratkozás a várólistára</v-btn>
    </template>
  </v-card>
</template>
