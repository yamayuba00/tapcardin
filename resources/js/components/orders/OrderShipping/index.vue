<script setup>
// Panel pengiriman pesanan: metode & ongkos, alamat tujuan, nomor resi (salin), perjalanan paket, dan riwayat kurir.
import { computed } from 'vue'
import { Check, Copy, ExternalLink, MapPin, NotebookText, PackageCheck, Phone, Truck, User } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import { dateTime, rupiah } from '@/lib/format'
import { useToastStore } from '@/stores/toast'

const props = defineProps({
  shipping: { type: Object, required: true },
  status: { type: String, required: true },
  track: { type: Object, default: null },
})
const toast = useToastStore()

const s = computed(() => props.shipping)
const paid = computed(() => ['paid', 'in_production', 'shipped', 'delivered'].includes(props.status))
const sent = computed(() => ['shipped', 'delivered'].includes(props.status))
const delivered = computed(() => props.status === 'delivered')

const badge = computed(() => (delivered.value ? ['ok', 'Diterima'] : sent.value ? ['info', 'Dalam pengiriman'] : paid.value ? ['warn', 'Disiapkan'] : props.status === 'cancelled' ? ['danger', 'Dibatalkan'] : ['muted', 'Belum dikirim']))

const steps = computed(() => {
  const all = [
    { label: 'Disiapkan', at: null, done: paid.value },
    { label: s.value.needs_address ? 'Diserahkan ke kurir' : 'Siap diambil', at: s.value.shipped_at, done: sent.value },
    ...(s.value.needs_address ? [{ label: 'Dalam perjalanan', at: null, done: delivered.value }] : []),
    { label: 'Diterima', at: s.value.delivered_at, done: delivered.value },
  ]
  const current = all.findIndex((x) => !x.done)

  return all.map((x, i) => ({ ...x, state: x.done ? 'done' : i === current && props.status !== 'cancelled' ? 'current' : 'todo' }))
})

const addressLines = computed(() => [
  s.value.address_line,
  [s.value.district && `Kec. ${s.value.district}`, s.value.city].filter(Boolean).join(', '),
  [s.value.province, s.value.postal_code].filter(Boolean).join(' '),
].filter(Boolean))

const copy = () => navigator.clipboard?.writeText(s.value.tracking_number).then(() => toast.ok('Nomor resi disalin.'), () => toast.error('Gagal menyalin.'))
</script>

<template>
  <div class="grid gap-5 text-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <AppBadge :tone="badge[0]">{{ badge[1] }}</AppBadge>
      <span v-if="s.fee" class="font-mono text-muted">Ongkir {{ rupiah(s.fee) }}</span>
      <span v-else class="text-muted">Gratis ongkir</span>
    </div>

    <div class="flex items-start gap-3">
      <span class="grid size-9 flex-none place-items-center rounded-md bg-surface-2 text-accent-text"><Truck class="size-5" aria-hidden="true" /></span>
      <div class="grid min-w-0">
        <span class="font-semibold">{{ s.method ?? 'Pengiriman' }}</span>
        <span v-if="s.eta" class="text-muted">Estimasi {{ s.eta }}</span>
      </div>
    </div>

    <section v-if="s.needs_address" class="grid gap-3 border-t border-line pt-4">
      <h3 class="label">Dikirim ke</h3>
      <p class="flex items-center gap-2 font-medium"><User class="size-4 flex-none text-muted" aria-hidden="true" /> {{ s.recipient_name }}</p>
      <p class="flex items-center gap-2"><Phone class="size-4 flex-none text-muted" aria-hidden="true" /> <span class="font-mono">{{ s.recipient_phone }}</span></p>
      <div class="flex items-start gap-2">
        <MapPin class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" />
        <address class="grid gap-0.5 not-italic text-muted"><span v-for="l in addressLines" :key="l">{{ l }}</span></address>
      </div>
      <p v-if="s.notes" class="flex items-start gap-2 text-muted"><NotebookText class="mt-0.5 size-4 flex-none" aria-hidden="true" /> {{ s.notes }}</p>
    </section>
    <p v-else class="border-t border-line pt-4 text-muted">Tidak ada pengiriman kurir — pesanan diambil langsung sesuai metode di atas.</p>

    <section v-if="s.needs_address" class="grid gap-2 border-t border-line pt-4">
      <h3 class="label">Nomor resi</h3>
      <div v-if="s.tracking_number" class="flex items-center justify-between gap-2 rounded-md border border-line bg-surface-2 px-3 py-2.5">
        <div class="grid min-w-0">
          <span v-if="s.courier" class="text-xs uppercase tracking-wider text-muted">{{ s.courier }}</span>
          <span class="truncate font-mono text-base font-semibold">{{ s.tracking_number }}</span>
        </div>
        <button type="button" class="inline-flex min-h-9 flex-none cursor-pointer items-center gap-1.5 rounded-md border border-line-strong px-3 text-xs font-medium hover:bg-line" @click="copy">
          <Copy class="size-3.5" aria-hidden="true" /> Salin
        </button>
      </div>
      <a v-if="s.tracking_number && s.track_url" :href="s.track_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 text-sm"><ExternalLink class="size-4" aria-hidden="true" /> Lacak di situs {{ s.courier }}</a>
      <p v-else-if="!s.tracking_number" class="rounded-md border border-dashed border-line-strong px-3 py-2.5 text-muted">
        {{ paid ? 'Belum ada resi — muncul di sini begitu pesanan diserahkan ke kurir.' : 'Resi tersedia setelah pesanan dibayar dan dikirim.' }}
      </p>
    </section>

    <section class="grid gap-3 border-t border-line pt-4">
      <h3 class="label">Perjalanan paket</h3>
      <ol class="grid gap-0">
        <li v-for="(st, i) in steps" :key="st.label" class="relative grid grid-cols-[24px_minmax(0,1fr)] gap-3 pb-4 last:pb-0">
          <span v-if="i < steps.length - 1" :class="['absolute top-6 bottom-0 left-[11px] w-px', st.done ? 'bg-ok' : 'bg-line']" aria-hidden="true"></span>
          <span :class="['relative grid size-6 place-items-center rounded-full border text-xs', st.state === 'done' ? 'border-ok bg-solid-ok text-on-solid' : st.state === 'current' ? 'border-accent bg-accent text-accent-ink' : 'border-line-strong text-muted']" aria-hidden="true">
            <Check v-if="st.state === 'done'" class="size-3.5" /><PackageCheck v-else-if="st.state === 'current'" class="size-3.5" /><template v-else>{{ i + 1 }}</template>
          </span>
          <div class="grid pt-0.5">
            <span :class="st.state === 'todo' ? 'text-muted' : 'font-medium'">{{ st.label }}</span>
            <span v-if="st.at" class="text-xs text-muted">{{ dateTime(st.at) }}</span>
          </div>
        </li>
      </ol>
    </section>

    <section v-if="track" class="grid gap-2 rounded-md border border-line p-3">
      <h3 class="label">Pelacakan kurir · {{ track.summary }}</h3>
      <p v-if="track.simulated" class="text-xs text-warn">Simulasi — bukan data kurir sungguhan.</p>
      <ol class="grid gap-2">
        <li v-for="h in track.history" :key="h.at + h.label" class="grid gap-0.5 border-l-2 border-line pl-3">
          <span>{{ h.label }}<span v-if="h.location" class="text-muted"> · {{ h.location }}</span></span>
          <span class="font-mono text-xs text-muted">{{ dateTime(h.at) }}</span>
        </li>
      </ol>
    </section>

    <p v-if="sent" class="rounded-md bg-surface-2 px-3 py-2 text-muted">Kartu sudah tertaut ke akun Anda — begitu tiba, tempelkan ke ponsel untuk mengaktifkan (tanpa kode).</p>
  </div>
</template>
