<script setup lang="ts">
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import ImageUpload from '@/components/ImageUpload.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useBusinessStore } from '@/stores/business'
import { onMounted, ref } from 'vue'

interface BookingPage {
  logo_url: string | null
  cover_url: string | null
  description: string | null
  extra_info: string | null
  group_sessions_enabled: boolean
  rentals_enabled: boolean
  booking_url: string
}

const store = useBusinessStore()
const b = store.current!
const form = useForm({ description: '', extra_info: '', group_sessions_enabled: false, rentals_enabled: false })
const bookingUrl = ref('')
const logoUrl = ref<string | null>(null)
const coverUrl = ref<string | null>(null)
const loading = ref(true)
const saved = ref(false)

onMounted(async () => {
  const page = await api<BookingPage>(`/businesses/${b.id}/booking-page`)
  Object.assign(form.values, {
    description: page.description ?? '',
    extra_info: page.extra_info ?? '',
    group_sessions_enabled: page.group_sessions_enabled,
    rentals_enabled: page.rentals_enabled,
  })
  bookingUrl.value = page.booking_url
  logoUrl.value = page.logo_url
  coverUrl.value = page.cover_url
  loading.value = false
})

async function save() {
  saved.value = false
  const v = form.values
  const ok = await form.submit(async () => {
    await api(`/businesses/${b.id}/booking-page`, {
      method: 'PUT',
      json: { description: v.description || null, extra_info: v.extra_info || null, group_sessions_enabled: v.group_sessions_enabled, rentals_enabled: v.rentals_enabled },
    })
    await store.load(b.id, true) // a menü a bekapcsolt módokat a vállalkozás adatlapjáról olvassa
  })
  saved.value = ok
}
</script>

<template>
  <LoadingSpinner v-if="loading" />
  <form v-else class="card" novalidate @submit.prevent="save">
    <FormMessage v-if="saved" tone="ok" text="A foglalási oldal mentve." />
    <FormMessage :text="form.message.value || form.error('group_sessions_enabled') || form.error('rentals_enabled')" />

    <p class="mb-5 mt-0 text-sm text-muted">
      Foglalási oldalad: <a :href="bookingUrl" target="_blank" rel="noopener" class="font-semibold text-brand">{{ bookingUrl }}</a>
    </p>

    <ImageUpload v-model="logoUrl" label="Logó" :endpoint="`/businesses/${b.id}/booking-page/logo`" field="logo_url" hint="Négyzetes kép ajánlott (jpg, png vagy webp, legfeljebb 5 MB)." />
    <ImageUpload v-model="coverUrl" label="Borítókép" :endpoint="`/businesses/${b.id}/booking-page/cover`" field="cover_url" hint="Széles kép ajánlott (kb. 2000 × 900 px)." />

    <FormField label="Bemutatkozás" for="description" :error="form.error('description')" hint="A foglalási oldal tetején jelenik meg.">
      <textarea id="description" v-model="form.values.description" class="input !h-28 py-3" />
    </FormField>
    <FormField label="Tudnivalók" for="extra" :error="form.error('extra_info')" hint="pl. parkolás, megközelítés, mit hozzanak magukkal.">
      <textarea id="extra" v-model="form.values.extra_info" class="input !h-28 py-3" />
    </FormField>

    <h3 class="mb-2 mt-6 font-display text-lg font-bold">Foglalási módok</h3>
    <label class="mb-3 flex items-start gap-2.5 text-sm">
      <input v-model="form.values.group_sessions_enabled" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
      <span><b>Csoportos alkalmak</b><br /><span class="text-muted">Előre kiírt időpontok, korlátozott létszámmal (pl. jóga, edzés).</span></span>
    </label>
    <label class="mb-6 flex items-start gap-2.5 text-sm">
      <input v-model="form.values.rentals_enabled" type="checkbox" class="mt-0.5 size-[18px] accent-brand" />
      <span><b>Pálya- és teremfoglalás</b><br /><span class="text-muted">Az ügyfél pályát / termet bérel egy választott időtartamra.</span></span>
    </label>

    <button type="submit" class="btn-primary" :disabled="form.busy.value">Mentés</button>
  </form>
</template>
