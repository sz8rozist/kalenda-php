<script setup lang="ts">
import FormField from '@/components/FormField.vue'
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
  <form class="card" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A beállítások mentve." />
    <FormMessage :text="form.message.value" />

    <FormField label="Név" for="name" :error="form.error('name')">
      <input id="name" v-model="form.values.name" class="input" />
    </FormField>
    <FormField label="Kapcsolattartó email" for="email" :error="form.error('email')" hint="Ide érkeznek a foglalás-értesítők.">
      <input id="email" v-model="form.values.email" class="input" type="email" />
    </FormField>
    <FormField label="Telefon" for="phone" :error="form.error('phone')">
      <input id="phone" v-model="form.values.phone" class="input" type="tel" />
    </FormField>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField label="Cím" for="address" :error="form.error('address')">
        <input id="address" v-model="form.values.address" class="input" />
      </FormField>
      <FormField label="Város" for="city" :error="form.error('city')">
        <input id="city" v-model="form.values.city" class="input" />
      </FormField>
    </div>
    <FormField label="Időzóna" for="timezone" :error="form.error('timezone')">
      <select id="timezone" v-model="form.values.timezone" class="input">
        <option v-for="tz in TIMEZONES" :key="tz.value" :value="tz.value">{{ tz.label }}</option>
      </select>
    </FormField>
    <FormField label="Bemutatkozás" for="description" :error="form.error('description')">
      <textarea id="description" v-model="form.values.description" class="input !h-28 py-3" />
    </FormField>

    <p class="mb-5 text-sm text-muted">
      Foglalási oldal címe: <a :href="b.booking_url" target="_blank" class="font-semibold text-brand">{{ b.booking_url }}</a>
    </p>

    <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
  </form>
</template>
