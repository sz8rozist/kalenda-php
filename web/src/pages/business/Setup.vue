<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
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
  <div class="min-h-screen bg-background px-4 py-10">
    <div class="mx-auto mw-720">
      <div class="mb-6 d-flex align-center justify-space-between">
        <span class="[&_b]:!text-primary"><BrandLogo dark /></span>
        <a href="#" class="text-body-medium font-weight-medium text-medium-emphasis" @click.prevent="cancelRegistration">Mégsem, most nem szeretném</a>
      </div>

      <div class="mb-6 text-center">
        <h1 class="ma-0 font-display fs-32 font-weight-bold">Készítsd el az első vállalkozásod</h1>
        <p class="mt-2 text-medium-emphasis">Néhány perc, és már foglalható is vagy – az alapokat most állítjuk be.</p>
      </div>

      <ol class="mb-6 d-flex list-none align-center justify-center ga-3 pa-0 text-body-medium font-weight-medium">
        <template v-for="(label, i) in stepLabels" :key="label">
          <li class="d-flex align-center ga-2" :class="i + 1 <= step ? 'text-primary' : 'text-medium-emphasis'">
            <span class="d-grid sz-28 pic rounded-pill fs-13 font-weight-bold" :class="i + 1 <= step ? 'bg-primary text-white' : 'bg-line-soft'">
              {{ i + 1 < step ? '✓' : i + 1 }}
            </span>
            {{ label }}
          </li>
          <li v-if="i < stepLabels.length - 1" class="h-2 w-8 bg-line" aria-hidden="true" />
        </template>
      </ol>

      <v-card tag="form" novalidate @submit.prevent="step < totalSteps ? next() : submit()" class="pa-8">
        <FormMessage :text="form.message.value" />

        <!-- 1. lépés -->
        <template v-if="step === 1">
          <h2 class="mb-1 mt-0 font-display text-headline-small font-weight-bold">Vállalkozás adatai</h2>
          <p class="mb-5 mt-0 text-medium-emphasis">Ezeket bármikor módosíthatod a Beállítások között.</p>

          <v-text-field label="Vállalkozás neve" :error-messages="form.error('name')" hint="Ez jelenik meg az ügyfeleidnek – nem kell megegyeznie a saját neveddel." persistent-hint id="name" v-model="form.values.name" placeholder="pl. Kovács Fodrászat" />
          <p class="mb-4 rounded-lg bg-surface-variant px-4 py-3 text-body-medium text-medium-emphasis">
            A foglalás-értesítők a <b>{{ auth.user?.email }}</b> címre érkeznek majd – ezt később a Beállításokban módosíthatod.
          </p>
          <v-text-field type="tel" label="Telefonszám" :error-messages="form.error('phone')" id="phone" v-model="form.values.phone" placeholder="pl. +36301234567" />
          <div class="d-grid ga-4 cols-sm-2">
            <v-text-field label="Cím" :error-messages="form.error('address')" id="address" v-model="form.values.address" placeholder="pl. Főút 123" />
            <v-text-field label="Város" :error-messages="form.error('city')" id="city" v-model="form.values.city" placeholder="pl. Budapest" />
          </div>
          <v-select label="Időzóna" :error-messages="form.error('timezone')" id="timezone" :items="TIMEZONES" item-title="label" item-value="value" v-model="form.values.timezone" />

          <strong>Hogyan dolgozol?</strong>
          <p class="mb-3 mt-1 text-body-medium text-medium-emphasis">Ezt később bármikor megváltoztathatod.</p>
          <div class="d-grid ga-3 cols-sm-2">
            <button
              v-for="opt in [
                { solo: true, icon: User, title: 'Egyedül dolgozom', text: 'Az ügyfelek egyből szolgáltatást és időpontot választanak – nincs „válassz szakembert” lépés.' },
                { solo: false, icon: Users, title: 'Vannak munkatársaim', text: 'Munkatársakat vehetsz fel saját munkaidővel, szolgáltatásokkal és bejelentkezési fiókkal.' },
              ]"
              :key="String(opt.solo)"
              type="button"
              class="cursor-pointer rounded-lg bw-2 bg-white pa-4 text-left"
              :class="form.values.is_solo === opt.solo ? 'bc-brand' : 'bc-line'"
              @click="form.values.is_solo = opt.solo"
            >
              <component :is="opt.icon" :size="22" class="text-primary" />
              <div class="mt-2 font-weight-bold">{{ opt.title }}</div>
              <small class="text-medium-emphasis">{{ opt.text }}</small>
            </button>
          </div>
        </template>

        <!-- 2. lépés -->
        <template v-else-if="step === 2">
          <h2 class="mb-1 mt-0 font-display text-headline-small font-weight-bold">Mit foglalhatnak nálad?</h2>
          <p class="mb-5 mt-0 text-medium-emphasis">Legalább egy szolgáltatás kell ahhoz, hogy legyen mire foglalni – ezt bármikor bővítheted a Szolgáltatások oldalon.</p>

          <div v-for="(row, i) in services" :key="i" class="position-relative mb-3 rounded-lg border bc-soft bg-s2-50 pa-4">
            <v-btn variant="text" size="small" density="comfortable" color="primary" v-if="services.length > 1" type="button" aria-label="Törlés" @click="services.splice(i, 1)" class="position-absolute pos-r-8 pos-t-8 pa-1 text-medium-emphasis">
              <X :size="18" />
            </v-btn>
            <v-text-field label="Szolgáltatás neve" :error-messages="form.error(`services.${i}.name`)" :id="`sname${i}`" v-model="row.name" placeholder="pl. Női hajvágás" :for="`sname${i}`" />
            <div class="d-grid ga-4 cols-sm-2">
              <v-text-field type="number" label="Időtartam (perc)" :error-messages="form.error(`services.${i}.duration_minutes`)" :id="`sdur${i}`" v-model.number="row.duration_minutes" min="5" max="480" step="5" :for="`sdur${i}`" />
              <v-text-field type="number" label="Ár (Ft)" :error-messages="form.error(`services.${i}.price_huf`)" hint="opcionális" persistent-hint :id="`sprice${i}`" v-model.number="row.price_huf" min="0" step="500" :for="`sprice${i}`" />
            </div>
          </div>
          <v-btn variant="outlined" type="button" @click="services.push({ name: '', duration_minutes: 30, price_huf: null })" class="w-100"><Plus :size="18" /> Újabb szolgáltatás</v-btn>
        </template>

        <!-- 3. lépés (csak csapat módban) -->
        <template v-else>
          <h2 class="mb-1 mt-0 font-display text-headline-small font-weight-bold">Kik dolgoznak veled?</h2>
          <p class="mb-5 mt-0 text-medium-emphasis">Opcionális – kihagyhatod, és később a Munkatársak oldalon veszed fel őket. Te (mint tulajdonos) már most is foglalható vagy.</p>

          <div v-for="(row, i) in staff" :key="i" class="position-relative mb-3 rounded-lg border bc-soft bg-s2-50 pa-4">
            <v-btn variant="text" size="small" density="comfortable" color="primary" type="button" aria-label="Törlés" @click="staff.splice(i, 1)" class="position-absolute pos-r-8 pos-t-8 pa-1 text-medium-emphasis"><X :size="18" /></v-btn>
            <div class="d-grid ga-4 cols-sm-2">
              <v-text-field label="Név" :error-messages="form.error(`staff.${i}.name`)" :id="`mname${i}`" v-model="row.name" placeholder="pl. Nagy Anna" :for="`mname${i}`" />
              <v-text-field type="email" label="E-mail" :error-messages="form.error(`staff.${i}.email`)" hint="opcionális" persistent-hint :id="`memail${i}`" v-model="row.email" :for="`memail${i}`" />
            </div>
          </div>
          <v-btn variant="outlined" type="button" @click="staff.push({ name: '', email: '' })" class="w-100"><Plus :size="18" /> Munkatárs hozzáadása</v-btn>
        </template>

        <div class="mt-6 d-flex ga-3">
          <v-btn variant="outlined" v-if="step > 1" type="button" @click="step--">← Vissza</v-btn>
          <v-btn color="primary" v-if="step < totalSteps" type="submit" :disabled="!canProceed" class="flex-grow-1">Tovább →</v-btn>
          <v-btn color="primary" v-else type="submit" :disabled="!canProceed || form.busy.value" class="flex-grow-1">
            {{ form.busy.value ? 'Létrehozás…' : 'Vállalkozás indítása' }}
          </v-btn>
        </div>
      </v-card>

      <p class="mt-4 rounded-lg bg-brand-soft px-4 py-3 text-body-medium text-medium-emphasis">
        A nyitvatartást alapértelmezésre állítjuk (H–P 9–17, Szo 9–13) – ezt is bármikor módosíthatod a Nyitvatartás oldalon.
      </p>
    </div>
  </div>
</template>
