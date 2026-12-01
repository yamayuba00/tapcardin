<script setup>
// Label pengiriman cetak untuk pesanan berkurir: penerima, alamat, kurir, nomor resi otomatis, dan isi paket —
// supaya staf tidak menyalin alamat satu per satu. Kertas selalu terang (bukan mengikuti tema) agar terbaca saat dicetak.
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { Printer } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { useAsync } from '@/composables/useAsync'

const id = useRoute().params.id
const print = () => window.print()
const { data: o } = useAsync(() => adminApi.order(id))

const lines = computed(() => {
  const s = o.value?.shipping
  return s ? [s.address_line, [s.district && `Kec. ${s.district}`, s.city].filter(Boolean).join(', '), [s.province, s.postal_code].filter(Boolean).join(' ')].filter(Boolean) : []
})
const pcs = computed(() => (o.value?.items ?? []).reduce((n, i) => n + i.quantity, 0))
</script>

<template>
  <div class="print:hidden">
    <PageHeader eyebrow="Pesanan" title="Label pengiriman" :back="`/orders/${id}`" back-label="Detail pesanan">
      <AppButton :disabled="!o" @click="print"><Printer class="size-5" /> Cetak label</AppButton>
    </PageHeader>
  </div>

  <AppSkeleton v-if="!o" class="!h-96" />
  <p v-else-if="!o.shipping.needs_address" class="rounded-md border border-line-strong bg-surface-2 px-4 py-3 text-sm print:hidden">Pesanan ini diambil langsung, jadi tidak perlu label pengiriman.</p>
  <article v-else class="mx-auto grid w-full max-w-[440px] gap-4 border-2 border-ink-950 bg-bone-0 p-6 text-ink-950 print:max-w-none print:border print:p-4">
    <header class="flex items-start justify-between gap-4 border-b-2 border-ink-950 pb-3">
      <div class="grid">
        <span class="text-[11px] font-semibold uppercase tracking-widest">Dari</span>
        <span class="font-semibold">{{ o.sender.name }}</span>
        <span v-if="o.sender.phone" class="font-mono text-sm">{{ o.sender.phone }}</span>
        <span v-if="o.sender.address" class="text-sm">{{ o.sender.address }}</span>
      </div>
      <span class="shrink-0 border-2 border-ink-950 px-2 py-1 font-mono text-sm font-bold">{{ o.shipping.courier || '—' }}</span>
    </header>

    <section class="grid gap-0.5">
      <span class="text-[11px] font-semibold uppercase tracking-widest">Kepada</span>
      <span class="text-2xl font-bold leading-tight">{{ o.shipping.recipient_name }}</span>
      <span class="font-mono text-lg">{{ o.shipping.recipient_phone }}</span>
      <address class="mt-1 grid gap-0.5 text-lg not-italic leading-snug"><span v-for="l in lines" :key="l">{{ l }}</span></address>
      <p v-if="o.shipping.notes" class="mt-2 border border-ink-950 px-2 py-1 text-sm">Catatan: {{ o.shipping.notes }}</p>
    </section>

    <section class="grid gap-1 border-y-2 border-ink-950 py-3">
      <span class="text-[11px] font-semibold uppercase tracking-widest">Nomor resi</span>
      <span class="font-mono text-2xl font-bold tracking-wide">{{ o.shipping.tracking_number || 'Dibuat saat dikirim' }}</span>
    </section>

    <footer class="flex flex-wrap items-end justify-between gap-2 text-sm">
      <div class="grid">
        <span class="font-mono font-semibold">{{ o.number }}</span>
        <span>{{ o.items.length }} jenis · {{ pcs }} pcs</span>
      </div>
      <span class="font-semibold uppercase tracking-wider">Jangan ditekuk — kartu NFC</span>
    </footer>
  </article>
</template>
