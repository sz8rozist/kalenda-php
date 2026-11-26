<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import FormField from '@/components/FormField.vue'
import FormMessage from '@/components/FormMessage.vue'
import { useForm } from '@/composables/useForm'
import { api } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { TIMEZONES } from '@/types/business'
import { Plus, User, Users, X } from 'lucide-vue-next'
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

/** Vállalkozás létrehozása (onboarding): 1. adatok + üzemmód, 2. szolgáltatások, 3. munkatársak (csak csapat módban). */
const auth = useAuthStore()
const router = useRouter()

const form = useForm({ name: '', phone: '', address: '', city: '', timezone: 'Europe/Budapest', is_solo: true })
const services = reactive([{ name: '', duration_minutes: 30, price_huf: null as number | null }])
const staff = reactive<{ name: string; email: string }[]>([])
const step = ref(1)

const totalSteps = computed(() => (form.values.is_solo ? 2 : 3))
const stepLabels = computed(() => (form.values.is_solo ? ['Alapadatok', 'Szolgáltatások'] : ['Alapadatok', 'Szolgáltatások', 'Munkatársak']))

const canProceed = computed(() => {
  if (step.value === 1) return form.values.name.trim() !== ''
  if (step.value === 2) return services.length > 0 && services.every((s) => s.name.trim() !== '' && s.duration_minutes >= 5)
  return staff.every((s) => s.name.trim() !== '')
})

async function submit() {
  const payload = {
    ...form.values,
    services: services.map((s) => ({ name: s.name, duration_minutes: s.duration_minutes, price_huf: s.price_huf || null })),
    staff: form.values.is_solo ? [] : staff.map((s) => ({ name: s.name, email: s.email || null })),
  }
  const ok = await form.submit(async () => {
    await api('/businesses', { method: 'POST', json: payload })
    await auth.load(true)
  })
  if (ok) {
    await router.replace(auth.homePath)
    return
  }
  // A hibás mezőhöz tartozó lépésre ugrunk vissza.
  const keys = Object.keys(form.errors.value)
  if (keys.some((k) => ['name', 'phone', 'address', 'city', 'timezone', 'is_solo'].includes(k))) step.value = 1
  else if (keys.some((k) => k.startsWith('services'))) step.value = 2
}

async function next() {
  if (canProceed.value) step.value++
}

async function cancelRegistration() {
  if (!window.confirm('Biztosan megszakítod? A regisztrált fiókod törlődik.')) return
  await api('/me/registration', { method: 'DELETE' })
  auth.clear()
  await router.replace('/login')
}
</script>

<template>
  <div class="min-h-screen bg-page px-4 py-10">
    <div class="mx-auto max-w-[720px]">
      <div class="mb-6 flex items-center justify-between">
        <span class="[&_b]:!text-brand"><BrandLogo dark /></span>
        <a href="#" class="text-sm font-semibold text-muted" @click.prevent="cancelRegistration">Mégsem, most nem szeretném</a>
      </div>

      <div class="mb-6 text-center">
        <h1 class="m-0 font-display text-[32px] font-extrabold">Készítsd el az első vállalkozásod</h1>
        <p class="mt-1.5 text-muted">Néhány perc, és már foglalható is vagy – az alapokat most állítjuk be.</p>
      </div>

      <ol class="mb-6 flex list-none items-center justify-center gap-3 p-0 text-sm font-semibold">
        <template v-for="(label, i) in stepLabels" :key="label">
          <li class="flex items-center gap-2" :class="i + 1 <= step ? 'text-brand' : 'text-muted'">
            <span class="grid size-7 place-items-center rounded-full text-[13px] font-bold" :class="i + 1 <= step ? 'bg-brand text-white' : 'bg-line-soft'">
              {{ i + 1 < step ? '✓' : i + 1 }}
            </span>
            {{ label }}
          </li>
          <li v-if="i < stepLabels.length - 1" class="h-0.5 w-8 bg-line" aria-hidden="true" />
        </template>
      </ol>

      <form class="card !p-8" novalidate @submit.prevent="step < totalSteps ? next() : submit()">
        <FormMessage :text="form.message.value" />

        <!-- 1. lépés -->
        <template v-if="step === 1">
          <h2 class="mb-1 mt-0 font-display text-2xl font-bold">Vállalkozás adatai</h2>
          <p class="mb-5 mt-0 text-muted">Ezeket bármikor módosíthatod a Beállítások között.</p>

          <FormField label="Vállalkozás neve" for="name" :error="form.error('name')" hint="Ez jelenik meg az ügyfeleidnek – nem kell megegyeznie a saját neveddel.">
            <input id="name" v-model="form.values.name" class="input" placeholder="pl. Kovács Fodrászat" />
          </FormField>
          <p class="mb-4 rounded-xl bg-surface-2 px-3.5 py-3 text-sm text-ink-2">
            A foglalás-értesítők a <b>{{ auth.user?.email }}</b> címre érkeznek majd – ezt később a Beállításokban módosíthatod.
          </p>
          <FormField label="Telefonszám" for="phone" :error="form.error('phone')">
            <input id="phone" v-model="form.values.phone" class="input" type="tel" placeholder="pl. +36301234567" />
          </FormField>
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField label="Cím" for="address" :error="form.error('address')">
              <input id="address" v-model="form.values.address" class="input" placeholder="pl. Főút 123" />
            </FormField>
            <FormField label="Város" for="city" :error="form.error('city')">
              <input id="city" v-model="form.values.city" class="input" placeholder="pl. Budapest" />
            </FormField>
          </div>
          <FormField label="Időzóna" for="timezone" :error="form.error('timezone')">
            <select id="timezone" v-model="form.values.timezone" class="input">
              <option v-for="tz in TIMEZONES" :key="tz.value" :value="tz.value">{{ tz.label }}</option>
            </select>
          </FormField>

          <strong>Hogyan dolgozol?</strong>
          <p class="mb-3 mt-0.5 text-sm text-muted">Ezt később bármikor megváltoztathatod.</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <button
              v-for="opt in [
                { solo: true, icon: User, title: 'Egyedül dolgozom', text: 'Az ügyfelek egyből szolgáltatást és időpontot választanak – nincs „válassz szakembert” lépés.' },
                { solo: false, icon: Users, title: 'Vannak munkatársaim', text: 'Munkatársakat vehetsz fel saját munkaidővel, szolgáltatásokkal és bejelentkezési fiókkal.' },
              ]"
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
        </template>

        <!-- 2. lépés -->
        <template v-else-if="step === 2">
          <h2 class="mb-1 mt-0 font-display text-2xl font-bold">Mit foglalhatnak nálad?</h2>
          <p class="mb-5 mt-0 text-muted">Legalább egy szolgáltatás kell ahhoz, hogy legyen mire foglalni – ezt bármikor bővítheted a Szolgáltatások oldalon.</p>

          <div v-for="(row, i) in services" :key="i" class="relative mb-3 rounded-2xl border border-line-soft bg-surface-2/50 p-4">
            <button v-if="services.length > 1" type="button" class="absolute right-2 top-2 cursor-pointer border-0 bg-transparent p-1 text-muted" aria-label="Törlés" @click="services.splice(i, 1)">
              <X :size="18" />
            </button>
            <FormField label="Szolgáltatás neve" :for="`sname${i}`" :error="form.error(`services.${i}.name`)">
              <input :id="`sname${i}`" v-model="row.name" class="input" placeholder="pl. Női hajvágás" />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
              <FormField label="Időtartam (perc)" :for="`sdur${i}`" :error="form.error(`services.${i}.duration_minutes`)">
                <input :id="`sdur${i}`" v-model.number="row.duration_minutes" class="input" type="number" min="5" max="480" step="5" />
              </FormField>
              <FormField label="Ár (Ft)" :for="`sprice${i}`" :error="form.error(`services.${i}.price_huf`)" hint="opcionális">
                <input :id="`sprice${i}`" v-model.number="row.price_huf" class="input" type="number" min="0" step="500" />
              </FormField>
            </div>
          </div>
          <button type="button" class="btn-ghost w-full" @click="services.push({ name: '', duration_minutes: 30, price_huf: null })"><Plus :size="18" /> Újabb szolgáltatás</button>
        </template>

        <!-- 3. lépés (csak csapat módban) -->
        <template v-else>
          <h2 class="mb-1 mt-0 font-display text-2xl font-bold">Kik dolgoznak veled?</h2>
          <p class="mb-5 mt-0 text-muted">Opcionális – kihagyhatod, és később a Munkatársak oldalon veszed fel őket. Te (mint tulajdonos) már most is foglalható vagy.</p>

          <div v-for="(row, i) in staff" :key="i" class="relative mb-3 rounded-2xl border border-line-soft bg-surface-2/50 p-4">
            <button type="button" class="absolute right-2 top-2 cursor-pointer border-0 bg-transparent p-1 text-muted" aria-label="Törlés" @click="staff.splice(i, 1)"><X :size="18" /></button>
            <div class="grid gap-4 sm:grid-cols-2">
              <FormField label="Név" :for="`mname${i}`" :error="form.error(`staff.${i}.name`)">
                <input :id="`mname${i}`" v-model="row.name" class="input" placeholder="pl. Nagy Anna" />
              </FormField>
              <FormField label="E-mail" :for="`memail${i}`" :error="form.error(`staff.${i}.email`)" hint="opcionális">
                <input :id="`memail${i}`" v-model="row.email" class="input" type="email" />
              </FormField>
            </div>
          </div>
          <button type="button" class="btn-ghost w-full" @click="staff.push({ name: '', email: '' })"><Plus :size="18" /> Munkatárs hozzáadása</button>
        </template>

        <div class="mt-6 flex gap-3">
          <button v-if="step > 1" type="button" class="btn-ghost" @click="step--">← Vissza</button>
          <button v-if="step < totalSteps" type="submit" class="btn-primary flex-1" :disabled="!canProceed">Tovább →</button>
          <button v-else type="submit" class="btn-primary flex-1" :disabled="!canProceed || form.busy.value">
            {{ form.busy.value ? 'Létrehozás…' : 'Vállalkozás indítása' }}
          </button>
        </div>
      </form>

      <p class="mt-4 rounded-xl bg-brand-soft px-4 py-3 text-sm text-ink-2">
        A nyitvatartást alapértelmezésre állítjuk (H–P 9–17, Szo 9–13) – ezt is bármikor módosíthatod a Nyitvatartás oldalon.
      </p>
    </div>
  </div>
</template>
