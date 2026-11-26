<script setup lang="ts">
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { useBusinessStore } from '@/stores/business'
import type { Business } from '@/types/business'
import { User, Users } from 'lucide-vue-next'
import { ref } from 'vue'

const store = useBusinessStore()
const auth = useAuthStore()
const b = store.current!

const form = useForm({ is_solo: b.is_solo })
const saved = ref(false)

async function save() {
  saved.value = false
  const ok = await form.submit(async () => {
    store.set(await api<Business>(`/businesses/${b.id}/mode`, { method: 'PUT', json: { is_solo: form.values.is_solo } }))
    await auth.load(true) // a /me is tartalmazza az is_solo-t (menü)
  })
  saved.value = ok
}

const options = [
  { solo: true, icon: User, title: 'Egyedül dolgozom', text: 'Az ügyfelek egyből szolgáltatást és időpontot választanak – nincs „válassz szakembert” lépés.' },
  { solo: false, icon: Users, title: 'Vannak munkatársaim', text: 'Munkatársakat vehetsz fel saját munkaidővel, szolgáltatásokkal és bejelentkezési fiókkal.' },
]
</script>

<template>
  <form class="card" novalidate @submit.prevent="save">
    <p class="mb-4 mt-0 text-muted">Szóló módról csapat módra bármikor válthatsz. Visszaváltáshoz előbb a többi munkatársat törölni kell.</p>

    <FormMessage v-if="saved" tone="ok" text="Az üzemmód mentve." />
    <FormMessage :text="form.message.value || form.error('is_solo')" />

    <div class="mb-5 grid gap-3 sm:grid-cols-2">
      <button
        v-for="opt in options"
        :key="String(opt.solo)"
        type="button"
        class="cursor-pointer rounded-2xl border-2 bg-white p-4 text-left"
        :class="form.values.is_solo === opt.solo ? 'border-brand bg-brand-soft/40' : 'border-line'"
        @click="form.values.is_solo = opt.solo"
      >
        <component :is="opt.icon" :size="22" class="text-brand" />
        <div class="mt-2 font-bold">{{ opt.title }}</div>
        <small class="text-muted">{{ opt.text }}</small>
      </button>
    </div>

    <button type="submit" class="btn-primary" :disabled="form.busy.value || form.values.is_solo === b.is_solo">Mentés</button>
  </form>
</template>
