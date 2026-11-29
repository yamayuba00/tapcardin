<script setup>
// Fitur paket yang terkunci: gembok + "Buka di paket X" → halaman Paket & tagihan dengan paket itu terpilih.
// `unlock` = { key, name } paket termurah yang membuka fitur (dari server: BioPlan / PlanGate). Tanpa key → teks saja.
import { Lock } from 'lucide-vue-next'

defineProps({
  unlock: { type: Object, default: null },
  text: { type: String, default: '' }, // kalimat singkat apa yang terkunci, mis. "Ekspor CSV jawaban"
  inline: Boolean, // satu baris kecil (di dalam daftar / tombol)
})
</script>

<template>
  <span v-if="inline" class="inline-flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-muted">
    <Lock class="size-3.5 flex-none" aria-hidden="true" />
    <span v-if="text">{{ text }} ·</span>
    <RouterLink v-if="unlock?.key" :to="{ path: '/billing', query: { plan: unlock.key } }" class="font-semibold text-accent-text underline-offset-2 hover:underline">Buka di paket {{ unlock.name }}</RouterLink>
    <span v-else>Tersedia di paket {{ unlock?.name ?? 'yang lebih tinggi' }}</span>
  </span>
  <div v-else class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border border-line bg-surface-2 px-4 py-3 text-sm">
    <Lock class="size-5 flex-none text-muted" aria-hidden="true" />
    <span class="min-w-0 flex-1">{{ text }}<template v-if="unlock?.name"> tersedia di paket <strong>{{ unlock.name }}</strong>.</template></span>
    <RouterLink v-if="unlock?.key" :to="{ path: '/billing', query: { plan: unlock.key } }" class="inline-flex min-h-11 items-center font-semibold text-accent-text underline-offset-2 hover:underline">Buka di paket {{ unlock.name }}</RouterLink>
  </div>
</template>
