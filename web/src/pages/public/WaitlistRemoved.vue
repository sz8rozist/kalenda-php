<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { api, ApiError } from '@/lib/api'
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

/** A várólista-levélben lévő leiratkozó link: megnyitáskor leiratkoztat. */
const route = useRoute()
const result = ref<{ service_name: string | null; business_name: string | null; business_slug: string | null } | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    result.value = await api(`/public/waitlist/${route.params.token}`, { method: 'DELETE' })
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'A leiratkozás nem sikerült.'
  }
})
</script>

<template>
  <FormMessage :text="error" />
  <p v-if="!result && !error" class="text-medium-emphasis">Egy pillanat…</p>
  <v-card tag="section" v-if="result" class="text-center pa-6">
    <h1 class="mt-0 font-display fs-28 font-weight-bold">Leiratkoztál a várólistáról</h1>
    <p class="text-medium-emphasis">
      Többé nem küldünk értesítőt a(z) <b>{{ result.service_name }}</b> szolgáltatásról ({{ result.business_name }}).
    </p>
    <v-btn color="primary" v-if="result.business_slug" :to="`/booking/${result.business_slug}`" prepend-icon="$plus">Új időpont foglalása</v-btn>
  </v-card>
</template>
