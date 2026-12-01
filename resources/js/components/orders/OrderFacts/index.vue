<script setup>
// Ringkasan fakta pesanan: nomor, tanggal, pembayaran, total, pengiriman, resi — sekali lihat.
import { computed } from 'vue'
import { dateTime, rupiah } from '@/lib/format'

const props = defineProps({ order: { type: Object, required: true } })

const facts = computed(() => {
  const o = props.order
  return [
    ['Nomor pesanan', o.number, true],
    ['Dibuat', dateTime(o.created_at)],
    ['Pembayaran', o.payment?.paid_at ? `${dateTime(o.payment.paid_at)}${o.payment.method ? ` · ${o.payment.method}` : ''}` : o.status === 'cancelled' ? 'Dibatalkan' : 'Belum dibayar'],
    ['Invoice', o.invoice?.number ?? '—', true],
    ['Jumlah item', `${o.items_count} jenis · ${o.items.reduce((n, i) => n + i.quantity, 0)} pcs`],
    ['Total', rupiah(o.total), true],
    ['Pengiriman', [o.shipping.method, o.shipping.eta].filter(Boolean).join(' · ') || '—'],
    ['Resi', o.shipping.tracking_number ? `${o.shipping.courier ?? ''} ${o.shipping.tracking_number}`.trim() : 'Belum ada', !!o.shipping.tracking_number],
  ]
})
</script>

<template>
  <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-md border border-line bg-line text-sm sm:grid-cols-4">
    <div v-for="[k, v, mono] in facts" :key="k" class="grid content-start gap-0.5 bg-surface px-4 py-3">
      <dt class="text-xs text-muted">{{ k }}</dt>
      <dd :class="['break-words font-medium', mono ? 'font-mono' : '']">{{ v }}</dd>
    </div>
  </dl>
</template>
