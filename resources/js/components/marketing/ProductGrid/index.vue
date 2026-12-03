<script setup>
// Daftar produk untuk halaman utama: tiap produk = ikon, apa itu, untuk siapa, dan satu fakta.
// Fakta diisi dari katalog/config (lihat komentar di halaman Home), bukan teks bebas.
defineProps({
  items: { type: Array, required: true }, // { key, icon, name, what, who, fact }
})
</script>

<template>
  <ul class="grid gap-px overflow-hidden rounded-lg border border-line bg-line sm:grid-cols-2 lg:grid-cols-3">
    <li v-for="p in items" :key="p.key" class="lift-card grid content-start gap-2 bg-bg p-4 sm:gap-3 sm:p-6">
      <div class="flex items-center gap-3 sm:grid sm:gap-3">
        <span class="grid size-10 flex-none place-items-center rounded-md border border-line-strong">
          <component :is="p.icon" class="size-5 text-accent-text" aria-hidden="true" />
        </span>
        <h3 class="font-display text-lg font-bold sm:text-xl">{{ p.name }}</h3>
      </div>
      <p class="text-sm">{{ p.what }}</p>
      <p class="hidden text-sm sm:block"><span class="text-muted">Untuk:</span> {{ p.who }}</p>
      <p class="mt-auto border-t border-line pt-2 text-sm font-medium text-accent-text sm:pt-3">{{ p.fact }}</p>
    </li>
  </ul>
</template>
