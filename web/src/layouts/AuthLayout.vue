<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
</script>

<template>
  <div class="flex min-h-screen flex-wrap">
    <section class="flex flex-[1_1_420px] flex-col justify-between gap-10 bg-brand p-14 text-white">
      <BrandLogo :size="44" />
      <div>
        <h2 class="mb-4 font-display text-[40px] font-extrabold leading-[1.1] tracking-tight">
          Időpontfoglalás és vállalkozásirányítás egy helyen.
        </h2>
        <p class="max-w-[440px] text-[17px] leading-relaxed text-[#cfe9f7]">
          Naptár, ügyfelek, számlázás és online foglalási oldal – magyar vállalkozóknak.
        </p>
      </div>
      <small class="text-brand-light">© Kalenda</small>
    </section>
    <section class="flex flex-[1_1_480px] items-center justify-center p-6 sm:p-10">
      <RouterView />
    </section>
  </div>
</template>
