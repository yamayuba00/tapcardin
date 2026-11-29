<script setup>
// Kartu harga paket kartu digital (Gratis, Basic, Bisnis, Pro, Pro+) — dipakai landing & halaman Paket & tagihan.
// Tiap kartu: nama, "untuk siapa", harga per 3 bulan / per tahun (+ hemat tahunan), 3–4 poin, lalu tombol (slot #cta).
// Data dari server (plans: price_quarterly, price_yearly, yearly_saving, tagline, bullets, recommended).
import { Check } from 'lucide-vue-next'

defineProps({
  plans: { type: Array, required: true },
  cycle: { type: String, default: 'quarterly' }, // quarterly | yearly
  current: { type: String, default: null }, // paket aktif workspace
  selected: { type: String, default: null }, // paket yang dipilih dari tautan "Buka di paket X"
})
const rupiah = (n) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(n ?? 0)
const price = (p, cycle) => (cycle === 'yearly' ? p.price_yearly : p.price_quarterly)
</script>

<template>
  <div class="@container">
    <div class="grid gap-4 @xl:grid-cols-2 @4xl:grid-cols-3 @6xl:grid-cols-5">
      <article
        v-for="p in plans"
        :id="`paket-${p.key}`"
        :key="p.key"
        :class="[
          'relative grid scroll-mt-24 grid-rows-[auto_auto_1fr_auto] gap-4 rounded-lg border bg-surface p-5',
          p.recommended ? 'border-accent border-t-4' : 'border-line',
          selected === p.key ? 'outline-2 outline-offset-2 outline-accent' : '',
        ]"
      >
        <div class="grid gap-1">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-display text-xl font-bold">{{ p.name }}</h3>
            <span v-if="current === p.key" class="rounded-full border border-line-strong px-2.5 py-0.5 text-xs font-semibold">Paket Anda</span>
            <span v-else-if="p.recommended" class="rounded-full bg-accent px-2.5 py-0.5 text-xs font-semibold text-accent-ink">Rekomendasi</span>
          </div>
          <p class="text-sm text-muted">{{ p.tagline ?? 'Mulai tanpa biaya' }}</p>
        </div>
        <p class="grid gap-0.5">
          <span class="flex flex-wrap items-baseline gap-x-1">
            <span class="font-display text-[28px] leading-none font-bold whitespace-nowrap">{{ p.free ? 'Gratis' : rupiah(price(p, cycle)) }}</span>
            <span v-if="!p.free" class="text-sm whitespace-nowrap text-muted">/{{ cycle === 'yearly' ? 'tahun' : '3 bulan' }}</span>
          </span>
          <span v-if="!p.free && cycle === 'yearly' && p.yearly_saving" class="text-sm font-medium text-ok">Hemat {{ rupiah(p.yearly_saving) }}</span>
          <span v-else class="text-sm text-muted">{{ p.free ? 'selamanya' : `atau ${rupiah(p.price_yearly)}/tahun` }}</span>
        </p>
        <ul class="grid content-start gap-2 text-sm">
          <li v-for="b in p.bullets" :key="b" class="flex gap-2"><Check class="mt-0.5 size-4 flex-none text-ok" aria-hidden="true" /><span>{{ b }}</span></li>
        </ul>
        <div class="grid self-end"><slot name="cta" :plan="p" /></div>
      </article>
    </div>
  </div>
</template>
