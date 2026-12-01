<script setup>
// Status pembuatan pesanan untuk pemesan: tahap pesanan, posisi antrian, dan progres tiap item
// (kartu: antre → cetak → encode NFC → QC → siap kirim; lanyard: dibuat vendor).
import { Check, CircleDashed, Clock, Factory, Hourglass, Layers, ShieldQuestion } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import { num } from '@/lib/format'

defineProps({ production: { type: Object, required: true }, status: { type: String, required: true } })

const TONE = { pending_payment: 'warn', review: 'info', queued: 'info', in_production: 'info', shipped: 'ok', delivered: 'ok', cancelled: 'danger' }
</script>

<template>
  <div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-3">
      <AppBadge :tone="TONE[production.stage] ?? 'muted'">{{ production.stage_label }}</AppBadge>
      <p v-if="production.queue" class="flex items-center gap-2 text-sm">
        <Hourglass class="size-4 text-accent-text" aria-hidden="true" />
        <span v-if="production.queue.ahead === 0">Pesanan Anda <b>berikutnya</b> diproduksi.</span>
        <span v-else>Antrian ke-<b>{{ production.queue.position }}</b> · {{ num(production.queue.ahead) }} pesanan lain diproduksi lebih dulu.</span>
      </p>
    </div>

    <p v-if="production.stage === 'review'" class="flex items-start gap-2 rounded-md bg-surface-2 px-4 py-3 text-sm">
      <ShieldQuestion class="mt-0.5 size-5 flex-none text-info" aria-hidden="true" />
      Pesanan sedang kami tinjau sebelum produksi (pemeriksaan rutin). Biasanya selesai dalam satu hari kerja; Anda tidak perlu melakukan apa pun.
    </p>
    <p v-else-if="production.stage === 'pending_payment'" class="flex items-start gap-2 rounded-md bg-surface-2 px-4 py-3 text-sm">
      <Clock class="mt-0.5 size-5 flex-none text-warn" aria-hidden="true" /> Produksi dimulai setelah pembayaran terkonfirmasi.
    </p>

    <ul class="grid gap-3">
      <li v-for="it in production.items" :key="it.id" class="grid gap-3 rounded-md border border-line p-3 sm:p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div class="grid min-w-0">
            <span class="flex items-center gap-2 font-medium"><Layers class="size-4 flex-none text-muted" aria-hidden="true" /><span class="truncate">{{ it.label }}</span></span>
            <span class="text-xs text-muted">{{ num(it.quantity) }} pcs<template v-if="it.spec.length"> · {{ it.spec.join(' · ') }}</template></span>
          </div>
          <span class="flex items-center gap-1.5 text-sm font-medium"><Factory class="size-4 text-accent-text" aria-hidden="true" /> {{ it.stage_label }}</span>
        </div>

        <ol class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:gap-x-0">
          <li v-for="(s, n) in it.steps" :key="s.key" class="flex items-center gap-2 sm:flex-1 sm:min-w-[110px]">
            <span
              :class="['grid size-6 flex-none place-items-center rounded-full border text-xs', s.state === 'done' ? 'border-ok bg-solid-ok text-on-solid' : s.state === 'current' ? 'border-accent bg-accent text-accent-ink' : 'border-line-strong text-muted']"
              aria-hidden="true"
            ><Check v-if="s.state === 'done'" class="size-3.5" /><CircleDashed v-else-if="s.state === 'current'" class="size-3.5 animate-spin [animation-duration:3s]" /><template v-else>{{ n + 1 }}</template></span>
            <span :class="['text-xs sm:text-sm', s.state === 'todo' ? 'text-muted' : 'font-medium']">{{ s.label }}</span>
          </li>
        </ol>

        <p v-if="it.vendor" class="text-xs text-muted">Lanyard dibuat oleh vendor kami; tidak ada penghitungan kartu per tahap.</p>
        <dl v-else-if="it.cards" class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
          <div class="rounded-md bg-surface-2 px-3 py-2"><dt class="text-xs text-muted">Kartu dibuat</dt><dd class="font-mono">{{ num(it.cards.total) }}</dd></div>
          <div class="rounded-md bg-surface-2 px-3 py-2"><dt class="text-xs text-muted">Ter-encode NFC</dt><dd class="font-mono">{{ num(it.cards.encoded) }} / {{ num(it.cards.total) }}</dd></div>
          <div class="rounded-md bg-surface-2 px-3 py-2"><dt class="text-xs text-muted">Lolos QC</dt><dd class="font-mono">{{ num(it.cards.qc_passed) }} / {{ num(it.cards.total) }}</dd></div>
          <div class="rounded-md bg-surface-2 px-3 py-2"><dt class="text-xs text-muted">Sudah diaktifkan</dt><dd class="font-mono">{{ num(it.cards.activated) }}</dd></div>
        </dl>
        <p v-if="it.batch" class="text-xs text-muted">Batch produksi <span class="font-mono">{{ it.batch.code }}</span> · {{ it.batch.status_label }}</p>
      </li>
    </ul>
  </div>
</template>
