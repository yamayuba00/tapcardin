<script setup>
// Pemberitahuan pemesanan kartu fisik ditutup sementara (saklar dari panel). `block` = kartu penuh dengan tombol arah;
// tanpa `block` = spanduk ringkas di atas halaman lain (daftar pesanan, desain).
import { PackageX } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'

defineProps({ message: { type: String, default: '' }, block: Boolean })
</script>

<template>
  <section v-if="block" class="mx-auto grid w-full max-w-[560px] justify-items-center gap-4 rounded-lg border border-line-strong bg-surface px-6 py-10 text-center" role="status">
    <span class="grid size-14 place-items-center rounded-full bg-surface-2 text-warn"><PackageX class="size-8" aria-hidden="true" /></span>
    <h2 class="text-2xl">Pemesanan kartu fisik ditutup sementara</h2>
    <p class="text-muted">{{ message }}</p>
    <div class="flex flex-wrap justify-center gap-2">
      <AppButton to="/cards">Kartu digital saya</AppButton>
      <AppButton variant="secondary" to="/orders">Pesanan saya</AppButton>
    </div>
  </section>
  <p v-else class="flex items-start gap-3 rounded-md border border-line-strong bg-surface-2 px-4 py-3 text-sm" role="status">
    <PackageX class="mt-0.5 size-5 flex-none text-warn" aria-hidden="true" />
    <span>{{ message }}</span>
  </p>
</template>
