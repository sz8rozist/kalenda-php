<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { TIMEZONES, type Business } from '@/types/business'
import { ref } from 'vue'

const store = useBusinessStore()
const b = store.current!

const form = useForm({
  name: b.name,
  email: b.email,
  phone: b.phone ?? '',
  address: b.address ?? '',
  city: b.city ?? '',
  timezone: b.timezone,
  description: b.description ?? '',
})
const saved = ref(false)

async function save() {
  saved.value = false
  const v = form.values
  const ok = await form.submit(async () => {
    // Az üres mező törlést jelent (null) – az elmaradt mező a szerveren változatlan marad.
    const updated = await api<Business>(`/businesses/${b.id}`, {
      method: 'PATCH',
      json: { name: v.name, email: v.email, phone: v.phone || null, address: v.address || null, city: v.city || null, timezone: v.timezone, description: v.description || null },
    })
    store.set(updated)
  })
  saved.value = ok
}
</script>

<template>
  <v-card tag="form" novalidate @submit.prevent="save" class="pa-6">
    <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
    <FormMessage :text="form.message.value" />

    <v-text-field label="Név" :error-messages="form.error('name')" id="name" v-model="form.values.name" />
    <v-text-field type="email" label="Kapcsolattartó email" :error-messages="form.error('email')" hint="Ide érkeznek a foglalás-értesítők." persistent-hint id="email" v-model="form.values.email" />
    <v-text-field type="tel" label="Telefon" :error-messages="form.error('phone')" id="phone" v-model="form.values.phone" />
    <div class="d-grid ga-4 cols-sm-2">
      <v-text-field label="Cím" :error-messages="form.error('address')" id="address" v-model="form.values.address" />
      <v-text-field label="Város" :error-messages="form.error('city')" id="city" v-model="form.values.city" />
    </div>
    <v-select label="Időzóna" :error-messages="form.error('timezone')" id="timezone" :items="TIMEZONES" item-title="label" item-value="value" v-model="form.values.timezone" />
    <v-textarea label="Bemutatkozás" :error-messages="form.error('description')" id="description" v-model="form.values.description" class="h-28 py-3" />

    <p class="mb-5 text-body-medium text-medium-emphasis">
      Foglalási oldal címe: <a :href="b.booking_url" target="_blank" class="font-weight-medium text-primary">{{ b.booking_url }}</a>
    </p>

    <v-btn color="primary" type="submit" :disabled="form.busy.value">Mentés</v-btn>
  </v-card>
</template>
