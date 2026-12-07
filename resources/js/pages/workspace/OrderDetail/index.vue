<script setup>
// Detail pesanan: status & linimasa, item (desain yang diproduksi), pengiriman & resi, bayar ulang / batal sebelum dibayar.
// Setelah kembali dari halaman bayar (?paid=1), status pembayaran ditanyakan ke gateway beberapa saat.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CircleCheck, Clock, QrCode, Receipt, RefreshCw, X } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppModal from '@/components/ui/AppModal/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import CardOrderingNotice from '@/components/orders/CardOrderingNotice/index.vue'
import OrderFacts from '@/components/orders/OrderFacts/index.vue'
import OrderItems from '@/components/orders/OrderItems/index.vue'
import OrderProduction from '@/components/orders/OrderProduction/index.vue'
import OrderShipping from '@/components/orders/OrderShipping/index.vue'
import OrderTimeline from '@/components/orders/OrderTimeline/index.vue'
import { ordersApi } from '@/api/workspace'
import { useAction, useAsync } from '@/composables/useAsync'
import { useAuthStore } from '@/stores/auth'
import { useNotificationStore } from '@/stores/notifications'
import { dateTime, rupiah } from '@/lib/format'
import { formatPrintRange } from '@/lib/printEta'
import { ORDER_STATUS } from '@/lib/orders'

const route = useRoute()
const router = useRouter()
const id = route.params.id
const { data: o, error: loadError, reload } = useAsync(() => ordersApi.get(id))
const track = ref(null)
watch(() => o.value?.shipping?.tracking_number, async (no) => { if (no) track.value = (await ordersApi.tracking(id).catch(() => ({ data: null }))).data }, { immediate: true })
const { busy, run } = useAction()
const ordering = computed(() => useAuthStore().me?.features?.card_ordering ?? { open: true, message: '' })
const confirmCancel = ref(false)

let timer = null
let tries = 0
const gaveUp = ref(false)
async function check() {
  try { o.value = (await ordersApi.check(id, !!route.query.paid)).data } catch { /* coba lagi di putaran berikutnya */ }
  if (o.value?.status !== 'pending_payment') clearInterval(timer)
  else if (++tries > 45) { clearInterval(timer); gaveUp.value = true } // ±3 menit tanpa kabar lunas
}
// realtime aktif: kabar lunas datang lewat siaran, polling hanya cadangan (tiap 3 putaran = 12 dtk)
let beat = 0
const tickCheck = () => { if (useNotificationStore().mode === 'realtime' && ++beat % 3) return; check() }
function recheck() {
  tries = 0
  gaveUp.value = false
  clearInterval(timer)
  check()
  timer = setInterval(tickCheck, 4000)
}
// baru kembali dari gateway & sudah lunas: tampilkan ringkasan, bukan sekadar halaman pesanan biasa
// sudah membayar di gateway & menunggu konfirmasi: tombol bayar/batal disembunyikan (cegah bayar dua kali)
const waiting = computed(() => o.value?.status === 'pending_payment' && (!!o.value.payment_pending || !!route.query.paid))
const justPaid = computed(() => !!route.query.paid && !!o.value && !['pending_payment', 'cancelled'].includes(o.value.status))
// gateway menambahkan ?order_id=…&status=… ke alamat kembali — dibuang agar alamat tetap bersih (paid tetap untuk polling)
// Kembali dari gateway tanpa bayar (?status=cancelled|expired|failed): batalkan invoice terbuka sekarang (pesanan tetap bisa dibayar lagi)
const LEFT_STATUS = ['cancelled', 'canceled', 'expired', 'failed']
const leftReason = LEFT_STATUS.includes(String(route.query.status ?? '').toLowerCase()) && !route.query.paid ? String(route.query.status).toLowerCase() : null
onMounted(async () => {
  if (route.query.order_id || route.query.status) router.replace({ query: route.query.paid ? { paid: route.query.paid } : {} })
  if (leftReason) {
    try { o.value = (await ordersApi.abandonPayment(id, leftReason)).data } catch { /* batal otomatis oleh batas waktu */ }
  }
})
watch(o, (v) => {
  if (!v || !route.query.paid || v.status !== 'pending_payment' || timer) return
  check()
  timer = setInterval(tickCheck, 4000)
}, { immediate: true })
// kabar pesanan lewat realtime (lunas / dikirim) → langsung muat status terbaru
const notifications = useNotificationStore()
const unsubscribe = notifications.subscribe((type, d) => { if (type === 'order_status' && (!d?.id || d.id === id)) check() })
onBeforeUnmount(() => { clearInterval(timer); unsubscribe() })

async function pay() {
  const res = await run(() => ordersApi.pay(id)).catch(() => null)
  if (!res) return
  const u = new URL(res.data.payment_url, window.location.href)
  if (u.origin === window.location.origin) router.push(u.pathname + u.search)
  else window.location.assign(res.data.payment_url)
}
async function received() {
  const res = await run(() => ordersApi.received(id), 'Terima kasih, pesanan ditandai diterima.').catch(() => null)
  if (res) o.value = res.data
}
async function cancel() {
  const res = await run(() => ordersApi.cancel(id), 'Pesanan dibatalkan.').catch(() => null)
  confirmCancel.value = false
  if (res) o.value = res.data
}
</script>

<template>
  <section v-if="!o && loadError" class="mx-auto grid w-full max-w-[560px] justify-items-center gap-4 rounded-lg border border-line-strong bg-surface px-6 py-8 text-center" role="alert">
    <h2 class="text-xl">Pesanan tidak bisa dimuat</h2>
    <p class="text-muted">{{ loadError.message || 'Terjadi gangguan saat memuat pesanan.' }} Jika Anda baru saja membayar, pembayaran tetap tercatat — coba muat ulang beberapa saat lagi.</p>
    <div class="flex flex-wrap justify-center gap-2">
      <AppButton @click="reload"><RefreshCw class="size-5" /> Muat ulang</AppButton>
      <AppButton variant="secondary" to="/orders">Ke daftar pesanan</AppButton>
    </div>
  </section>
  <div v-else-if="!o" class="grid gap-4" aria-busy="true" aria-label="Memuat pesanan">
    <AppSkeleton class="!h-24" />
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
      <div class="grid gap-4"><AppSkeleton class="!h-64" /><AppSkeleton class="!h-56" /></div>
      <div class="grid gap-4"><AppSkeleton class="!h-40" /><AppSkeleton class="!h-72" /></div>
    </div>
  </div>
  <template v-else>
    <PageHeader :title="o.number" back="/orders" back-label="Pesanan">
      <template #meta><AppBadge :tone="ORDER_STATUS[o.status]?.tone">{{ o.status_label }}</AppBadge></template>
      <template v-if="o.status === 'pending_payment' && !waiting">
        <AppButton variant="ghost" @click="confirmCancel = true"><X class="size-5" /> Batalkan</AppButton>
        <AppButton v-if="ordering.open" :loading="busy" @click="pay"><QrCode class="size-5" /> Bayar {{ rupiah(o.total) }} dengan QRIS</AppButton>
      </template>
      <AppButton v-if="o.status === 'shipped'" :loading="busy" @click="received">Saya sudah menerima pesanan</AppButton>
      <AppButton v-if="o.invoice" variant="secondary" :to="`/billing/invoices/${o.invoice.id}`"><Receipt class="size-5" /> {{ o.status === 'pending_payment' ? 'Invoice' : 'Kuitansi' }}</AppButton>
    </PageHeader>

    <CardOrderingNotice v-if="o.status === 'pending_payment' && !ordering.open" :message="ordering.message" />
    <section v-if="justPaid" class="grid justify-items-center gap-3 rounded-lg border border-ok bg-surface px-6 py-8 text-center" aria-live="polite">
      <span class="grid size-14 place-items-center rounded-full bg-surface-2 text-ok"><CircleCheck class="size-8" /></span>
      <h2 class="text-2xl">Pembayaran berhasil</h2>
      <p class="text-muted">{{ rupiah(o.total) }} untuk pesanan {{ o.number }} sudah kami terima. Pesanan masuk antrean produksi — status dan resi bisa dipantau di halaman ini.</p>
      <div class="flex flex-wrap justify-center gap-2">
        <AppButton v-if="o.invoice" variant="secondary" :to="`/billing/invoices/${o.invoice.id}`"><Receipt class="size-5" /> Lihat kuitansi</AppButton>
        <AppButton variant="secondary" to="/orders">Semua pesanan</AppButton>
      </div>
    </section>
    <p v-if="leftReason && o.status === 'pending_payment' && !waiting" class="rounded-md border border-warn px-4 py-3 text-sm" role="status">
      <b>{{ leftReason === 'expired' ? 'Waktu di halaman pembayaran habis.' : leftReason === 'failed' ? 'Pembayaran tidak berhasil.' : 'Anda membatalkan pembayaran.' }}</b>
      Tagihan sebelumnya sudah dibatalkan dan tidak ada uang yang ditarik. Tekan <b>Bayar</b> untuk membuat tagihan baru.
    </p>
    <div v-if="waiting" class="grid gap-2 rounded-md bg-surface-2 px-4 py-3 text-sm" aria-live="polite">
      <p v-if="!gaveUp" class="flex items-center gap-2"><Clock class="size-5 animate-pulse text-accent-text" /> Menunggu konfirmasi pembayaran… halaman ini diperbarui otomatis.</p>
      <template v-else>
        <p>Konfirmasi dari gateway belum masuk. Jika Anda sudah membayar, pesanan akan otomatis berubah begitu pembayaran terkonfirmasi (bisa beberapa menit) — Anda tidak perlu membayar lagi.</p>
        <div><AppButton variant="secondary" @click="recheck"><RefreshCw class="size-5" /> Periksa lagi</AppButton></div>
      </template>
    </div>
    <p v-if="o.status === 'cancelled' && o.cancel_reason" class="rounded-md border border-line-strong px-4 py-3 text-sm">Dibatalkan: {{ o.cancel_reason }}</p>

    <OrderFacts :order="o" />

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
      <div class="grid gap-4">
      <AppPanel title="Status pembuatan & antrian">
        <OrderProduction :production="o.production" :status="o.status" />
      </AppPanel>
      <AppPanel title="Isi pesanan">
        <div class="grid gap-4">
          <OrderItems :items="o.items" />
          <dl class="grid gap-1 border-t border-line pt-3 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="font-mono">{{ rupiah(o.subtotal) }}</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ o.shipping.method ?? 'Pengiriman' }}</dt><dd class="font-mono">{{ o.shipping_fee ? rupiah(o.shipping_fee) : 'Gratis' }}</dd></div>
            <div v-if="o.discount" class="flex justify-between text-ok"><dt>Promo {{ o.promo }}</dt><dd class="font-mono">−{{ rupiah(o.discount) }}</dd></div>
            <div class="flex justify-between text-base font-semibold"><dt>Total</dt><dd class="font-display text-xl">{{ rupiah(o.total) }}</dd></div>
          </dl>
        </div>
      </AppPanel>
      <AppPanel title="Pembayaran">
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
          <div class="grid gap-0.5"><dt class="text-muted">Status</dt><dd class="font-medium">{{ o.payment.paid_at ? 'Lunas' : o.status === 'cancelled' ? 'Dibatalkan' : o.payment_pending ? 'Menunggu konfirmasi' : 'Belum dibayar' }}</dd></div>
          <div class="grid gap-0.5"><dt class="text-muted">Metode</dt><dd class="font-medium">{{ o.payment.method ?? 'QRIS' }}</dd></div>
          <div class="grid gap-0.5"><dt class="text-muted">Dibayar pada</dt><dd class="font-medium">{{ o.payment.paid_at ? dateTime(o.payment.paid_at) : '—' }}</dd></div>
          <div class="grid gap-0.5"><dt class="text-muted">Jumlah</dt><dd class="font-mono font-medium">{{ rupiah(o.total) }}</dd></div>
          <div v-if="o.invoice" class="grid gap-0.5 sm:col-span-2"><dt class="text-muted">Invoice</dt><dd><RouterLink :to="`/billing/invoices/${o.invoice.id}`" class="font-mono">{{ o.invoice.number }}</RouterLink></dd></div>
        </dl>
      </AppPanel>
      </div>

      <div class="grid gap-4">
        <AppPanel v-if="o.print?.eta_min" title="Estimasi cetak">
          <div class="grid gap-2 text-sm">
            <p class="font-medium">Estimasi cetak: {{ formatPrintRange(o.print.eta_min, o.print.eta_max) }}</p>
            <p v-if="o.status === 'pending_payment'" class="text-xs text-muted">Perkiraan jika dibayar hari ini; jadwal resmi ditetapkan saat pembayaran diterima.</p>
            <p v-if="o.print.note" class="text-xs text-warn">{{ o.print.note }}</p>
            <ul class="grid gap-1">
              <li v-for="i in o.items" :key="i.id" class="flex justify-between gap-3">
                <span class="min-w-0 truncate">{{ i.label }}</span>
                <span class="shrink-0 font-mono text-xs text-muted">{{ formatPrintRange(i.print?.eta_min, i.print?.eta_max) ?? '—' }}</span>
              </li>
            </ul>
            <p class="text-xs text-muted">Pengiriman dihitung setelah cetak selesai.</p>
          </div>
        </AppPanel>
        <AppPanel title="Status"><OrderTimeline :timeline="o.timeline" /></AppPanel>
        <AppPanel title="Pengiriman"><OrderShipping :shipping="o.shipping" :status="o.status" :track="track" /></AppPanel>
      </div>
    </div>

    <AppModal v-if="confirmCancel" size="sm" title="Batalkan pesanan?" description="Pesanan belum dibayar, jadi tidak ada tagihan yang perlu dikembalikan." @close="confirmCancel = false">
      <template #footer>
        <AppButton variant="secondary" @click="confirmCancel = false">Kembali</AppButton>
        <AppButton variant="danger" :loading="busy" @click="cancel">Batalkan pesanan</AppButton>
      </template>
    </AppModal>
  </template>
</template>
