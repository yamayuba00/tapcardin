<script setup>
// OR-05 — Paket & tagihan: paket aktif + pemakaian, pilihan paket (personal: kartu digital per 3 bulan / 1 tahun +
// tabel perbandingan; perusahaan: per 6 bulan), checkout (ringkasan → halaman bayar gateway), tagihan terbuka / masa
// tenggang, batal/lanjutkan langganan, riwayat invoice (server-side). ?plan=X memilih paket (dari "Buka di paket X"),
// ?plan=X&checkout=1 langsung membuka ringkasan checkout.
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowRight, Check, CircleCheck, Info, Lock, QrCode, Receipt, Smartphone, TriangleAlert, X } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppMeter from '@/components/ui/AppMeter/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppModal from '@/components/ui/AppModal/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import DigitalPlanCards from '@/components/billing/DigitalPlanCards/index.vue'
import PlanCompare from '@/components/billing/PlanCompare/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { billingApi, receiptsApi } from '@/api/workspace'
import { config } from '@/config'
import { useAction, useAsync } from '@/composables/useAsync'
import { usePagedList } from '@/composables/usePagedList'
import { clock, secondsLeft } from '@/lib/countdown'
import { date, dateTime } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const route = useRoute()
const router = useRouter()
if (route.hash === '#addons') router.replace('/addons') // tautan lama: Add-on kini punya menu sendiri
const auth = useAuthStore()
const toast = useToastStore()
const { data: b, reload } = useAsync(() => billingApi.get())
const { data: receipts } = useAsync(() => receiptsApi.list().then((r) => r.data ?? []))
const invoices = usePagedList(billingApi.invoices, {}, { url: false, sort: '-created_at', perPage: 10 })
const { busy, run } = useAction()
// [label pilihan, satuan harga, label periode]
const CYCLE = {
  monthly: ['Bulanan', 'bulan', '1 bulan'], quarterly: ['3 bulan', '3 bulan', '3 bulan'],
  yearly: ['1 tahun', 'tahun', '1 tahun'], semiannual: ['Per 6 bulan', '6 bulan', '6 bulan'],
}
const cycle = ref(CYCLE[route.query.cycle] ? route.query.cycle : 'quarterly')
const selected = ref(null) // paket yang dipilih lewat ?plan= (disorot di kartu harga)
// perusahaan hanya per 6 bulan; personal bulanan/tahunan
const salesUrl = config.salesWhatsappWorkspace ? `https://wa.me/${config.salesWhatsappWorkspace}` : null
const cycles = computed(() => [...new Set((b.value?.plans ?? []).flatMap((p) => p.cycles))])
// hemat tahunan terbesar (paket digital: 4 × per 3 bulan − Rp30.000) untuk label pilihan "1 tahun"
const maxSaving = computed(() => Math.max(0, ...(b.value?.plans ?? []).map((p) => p.yearly_saving ?? 0)))
const cycleOptions = (list) => list.map((c) => ({ value: c, label: c === 'yearly' && maxSaving.value ? `1 tahun · Hemat ${rupiah(maxSaving.value)}` : CYCLE[c][0] }))
watch(cycles, (c) => { if (c.length && !c.includes(cycle.value)) cycle.value = c[0] }, { immediate: true })
const cycleLabel = (c) => CYCLE[c]?.[2] ?? c
const choosing = ref(null) // plan yang sedang di-checkout
const cancelling = ref(false)
const voucherCode = ref('')
const voucher = ref(null) // { code, discount, total } hasil pratinjau
const voucherError = ref('')
const total = computed(() => (voucher.value ? voucher.value.total : price(choosing.value)))
watch([choosing, cycle], () => { voucher.value = null; voucherError.value = '' })
const canManage = computed(() => auth.can('billing.manage'))

const rupiah = (n) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(n ?? 0)
const price = (p) => p.prices?.[cycle.value] ?? 0
const current = computed(() => b.value?.plan)
const sub = computed(() => b.value?.subscription)
const STATUS = { issued: ['warn', 'Belum dibayar'], overdue: ['danger', 'Terlambat'], paid: ['ok', 'Lunas'], void: ['muted', 'Dibatalkan'], draft: ['muted', 'Draf'] }
const SUB = { active: ['ok', 'Aktif'], trialing: ['info', 'Uji coba'], past_due: ['danger', 'Menunggu pembayaran'], cancelled: ['muted', 'Berhenti'], expired: ['muted', 'Berakhir'] }
const gateway = computed(() => b.value?.gateway ?? null) // { code, name, method, simulator } atau null bila belum dikonfigurasi

// "Buka di paket X" membawa ?plan= → paket itu disorot & digulir ke tengah; ?checkout=1 → langsung ringkasan checkout
watch(b, (v) => {
  if (!v || !route.query.plan) return
  const p = v.plans.find((x) => x.key === route.query.plan && !x.free)
  if (p) {
    selected.value = p.key
    if (route.query.checkout && p.key !== current.value?.key) choosing.value = p
    else nextTick(() => document.getElementById(`paket-${p.key}`)?.scrollIntoView({ block: 'center' }))
  }
  router.replace({ query: { ...route.query, plan: undefined, cycle: undefined, checkout: undefined } })
}, { once: true })
if (route.query.paid) {
  toast.ok('Terima kasih! Pembayaran sedang dikonfirmasi — paket aktif begitu gateway memberi kabar.')
  router.replace({ query: {} })
}

const planNow = computed(() => b.value?.plans?.find((x) => x.key === current.value?.key))
// paket aktif: satu tombol — "Beli paket ini" saat uji coba, selain itu "Perpanjang paket ini"
function cta(p) {
  if (p.free) return null
  if (p.key === current.value?.key) return sub.value?.status === 'trialing' ? 'Beli paket ini' : 'Perpanjang paket ini'
  // lebih mahal = naik paket; lebih murah = pindah ke paket yang lebih kecil
  const up = !planNow.value || price(p) >= price(planNow.value)
  return up ? `Naik ke ${p.name}` : `Pindah ke ${p.name}`
}
const periodNote = computed(() => {
  if (!choosing.value || !current.value) return ''
  // paket lama (Personal Pro) → penerusnya (Pro): masa aktif disambung dari akhir periode sekarang
  if (b.value?.successor?.key === choosing.value.key) return 'Masa aktif disambung dari tanggal berakhir paket Anda sekarang.'
  if (choosing.value.key !== current.value.key) return 'Paket baru aktif hari ini. Sisa masa paket lama tidak dihitung.'
  return 'Masa aktif ditambah dari tanggal berakhir paket Anda sekarang. Jika sudah berakhir, dihitung mulai hari ini.'
})
async function applyVoucher() {
  voucherError.value = ''
  if (!voucherCode.value.trim()) return
  try {
    voucher.value = (await billingApi.voucher(voucherCode.value.trim(), choosing.value.key, cycle.value)).data
  } catch (e) {
    voucher.value = null
    voucherError.value = e.message
  }
}
async function pay() {
  const res = await run(() => billingApi.checkout(choosing.value.key, cycle.value, voucher.value?.code ?? null)).catch(() => null)
  if (!res) return
  if (!res.data.payment_url) {
    toast.ok(`Voucher diterapkan — paket ${choosing.value.name} langsung aktif.`)
    choosing.value = null
    voucherCode.value = ''
    reload()
    invoices.reload()
    return
  }
  go(res.data.payment_url)
}
async function payOpen() {
  const res = await run(() => billingApi.pay(b.value.open_invoice.id)).catch(() => null)
  if (res) go(res.data.payment_url)
}
/** Simulator ada di app ini (navigasi SPA); gateway asli = halaman luar. */
function go(url) {
  const u = new URL(url, window.location.href)
  if (u.origin === window.location.origin) router.push(u.pathname + u.search)
  else window.location.assign(url)
}
async function toggleCancel(resume) {
  const res = await run(() => billingApi.cancel(resume), resume ? 'Langganan dilanjutkan' : 'Langganan akan berhenti di akhir periode').catch(() => null)
  if (res) { b.value = res.data; cancelling.value = false }
}
// Riwayat tagihan: tagihan yang belum dibayar menampilkan hitung mundur hidup; yang lewat batas = Kedaluwarsa
const tickNow = ref(Date.now())
const ticker = setInterval(() => (tickNow.value = Date.now()), 1000)
onBeforeUnmount(() => clearInterval(ticker))
let listFetchedAt = Date.now()
watch(() => invoices.rows.value, () => (listFetchedAt = Date.now()))
const leftOf = (row) => secondsLeft(row.expires_at, row.server_now, listFetchedAt, tickNow.value)
/** [nada, label, sisa detik|null] — void yang lewat batas bayar = kedaluwarsa, yang dibatalkan sebelum batas = dibatalkan. */
function rowState(row) {
  const left = leftOf(row)
  if (row.status === 'paid') return ['ok', 'Lunas', null]
  if (row.status === 'void') return left === 0 ? ['muted', 'Kedaluwarsa', null] : ['muted', 'Dibatalkan', null]
  if (['issued', 'overdue'].includes(row.status)) return left === 0 ? ['muted', 'Kedaluwarsa', null] : ['warn', 'Belum dibayar', left]
  return STATUS[row.status] ?? ['muted', row.status, null]
}
// begitu hitung mundur baris habis, muat ulang daftar sekali agar status mengikuti server
watch(() => invoices.rows.value.some((r) => ['issued', 'overdue'].includes(r.status) && leftOf(r) === 0), (expired) => { if (expired) invoices.reload() })
const COLUMNS = [
  { key: 'number', label: 'Nomor', sortable: true }, { key: 'plan', label: 'Paket' }, { key: 'total', label: 'Total', sortable: true, align: 'right' },
  { key: 'status', label: 'Status' }, { key: 'deadline', label: 'Batas bayar' }, { key: 'created_at', label: 'Tanggal', sortable: true },
]
</script>

<template>
  <PageHeader eyebrow="Workspace" title="Paket & tagihan" />
  <div v-if="!b" class="grid gap-4"><AppSkeleton class="!h-40" /><AppSkeleton class="!h-96" /></div>
  <template v-else>
    <!-- peringatan -->
    <div v-if="b.expired" class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-3 rounded-md border border-danger bg-surface p-4 sm:flex sm:flex-wrap sm:items-center sm:px-4 sm:py-3">
      <Lock class="mt-0.5 size-5 flex-none text-danger" />
      <span class="min-w-0 flex-1 text-sm">Masa aktif workspace habis. Dashboard terkunci sampai diperpanjang; kartu karyawan tetap bisa di-tap. Pilih paket di bawah untuk membuka kembali.</span>
    </div>
    <div v-else-if="sub?.status === 'past_due'" class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-3 rounded-md border border-danger bg-surface p-4 sm:flex sm:flex-wrap sm:items-center sm:px-4 sm:py-3">
      <TriangleAlert class="mt-0.5 size-5 flex-none text-danger" />
      <span class="min-w-0 flex-1 text-sm">Periode paket sudah berakhir. Fitur {{ sub.plan }} tetap jalan sampai <strong>{{ date(sub.grace_until) }}</strong>; setelah itu {{ b.company ? 'dashboard workspace terkunci sampai diperpanjang' : 'workspace kembali ke paket gratis' }}.</span>
      <AppButton v-if="b.open_invoice && canManage" class="col-span-2 w-full sm:w-auto" :loading="busy" @click="payOpen">Bayar sekarang</AppButton>
    </div>
    <div v-else-if="b.open_invoice" class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-3 rounded-md border border-accent bg-surface p-4 sm:flex sm:flex-wrap sm:items-center sm:px-4 sm:py-3">
      <Receipt class="mt-0.5 size-5 flex-none text-accent-text" />
      <span class="min-w-0 flex-1 text-sm">Tagihan <strong>{{ b.open_invoice.number }}</strong> ({{ rupiah(b.open_invoice.total) }}) belum dibayar — berlaku sampai {{ dateTime(b.open_invoice.due_at) }}.</span>
      <div class="col-span-2 grid grid-cols-2 gap-2 sm:col-span-1 sm:flex">
        <AppButton variant="secondary" :to="`/billing/invoices/${b.open_invoice.id}`">Lihat</AppButton>
        <AppButton v-if="canManage" :loading="busy" @click="payOpen">Lanjutkan pembayaran</AppButton>
      </div>
    </div>

    <!-- paket aktif -->
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
      <AppPanel title="Paket Anda">
        <div class="grid gap-4">
          <div class="flex flex-wrap items-center gap-3">
            <span class="font-display text-2xl font-bold sm:text-[28px]">{{ current?.name }}</span>
            <AppBadge v-if="sub" :tone="SUB[sub.status][0]">{{ SUB[sub.status][1] }}</AppBadge>
            <AppBadge v-else tone="outline">Gratis selamanya</AppBadge>
          </div>
          <p v-if="sub" class="text-sm text-muted">
            {{ sub.status === 'trialing' ? 'Uji coba' : `Per ${cycleLabel(sub.cycle)}` }} ·
            <template v-if="sub.status === 'expired'">berakhir pada <strong class="text-fg">{{ date(sub.current_period_end) }}</strong></template>
            <template v-else-if="sub.cancel_at_period_end">berhenti pada <strong class="text-fg">{{ date(sub.current_period_end) }}</strong></template>
            <template v-else>periode berikutnya mulai <strong class="text-fg">{{ date(sub.current_period_end) }}</strong></template>
          </p>
          <p v-else class="text-sm text-muted">Upgrade kapan saja; kartu, bio link, dan koneksi Anda tetap utuh.</p>
          <div v-if="sub && canManage && ['active', 'trialing'].includes(sub.status)">
            <AppButton v-if="sub.cancel_at_period_end" variant="secondary" :loading="busy" @click="toggleCancel(true)">Lanjutkan langganan</AppButton>
            <AppButton v-else variant="ghost" @click="cancelling = true">Hentikan langganan</AppButton>
          </div>
        </div>
      </AppPanel>
      <AppPanel title="Pemakaian">
        <div class="grid gap-4">
          <AppMeter v-for="u in b.usage" :key="u.label" :label="u.label" :value="u.used" :max="u.limit" />
        </div>
      </AppPanel>
    </div>

    <!-- paket lama yang tidak dijual lagi -->
    <div v-if="b.successor && sub" class="flex items-start gap-3 rounded-md border border-line bg-surface p-4 text-sm">
      <Info class="mt-0.5 size-5 flex-none text-info" aria-hidden="true" />
      <span>Paket {{ current?.name }} tidak dijual lagi. Fitur Anda sama dengan paket <strong>{{ b.successor.name }}</strong> sampai {{ date(sub.current_period_end) }}; perpanjangan berikutnya memakai paket {{ b.successor.name }} dengan harga baru. Tagihan yang sudah terbit tidak berubah.</span>
    </div>

    <!-- pilih paket: personal = kartu digital -->
    <section v-if="!b.company" class="grid gap-5">
      <div class="grid gap-3 sm:flex sm:flex-wrap sm:items-end sm:justify-between">
        <div class="grid gap-1">
          <h2 class="text-xl">Pilih paket</h2>
          <p class="text-sm text-muted">Bayar per 3 bulan atau per tahun. Tap kartu digital tanpa batas di semua paket.</p>
        </div>
        <AppSegmented v-model="cycle" label="Periode tagihan" :options="cycleOptions(['quarterly', 'yearly'])" class="w-full sm:w-auto" />
      </div>
      <DigitalPlanCards :plans="b.plans" :cycle="cycle" :current="current?.key" :selected="selected">
        <template #cta="{ plan: p }">
          <AppButton v-if="cta(p) && canManage" :variant="p.key !== current?.key && (p.key === selected || (!selected && p.recommended)) ? 'primary' : 'secondary'" block @click="choosing = p">{{ cta(p) }}</AppButton>
        </template>
      </DigitalPlanCards>
      <PlanCompare v-if="b.comparison" :plans="b.plans" :rows="b.comparison" :selected="selected" />
      <p class="flex items-center gap-2 text-sm text-muted"><Lock class="size-4" /> <template v-if="gateway">Pembayaran aman lewat {{ gateway.simulator ? 'gateway simulasi (mode pengembangan)' : gateway.name }}.</template><template v-else>Pembayaran online sedang disiapkan.</template></p>
    </section>

    <!-- perbandingan paket perusahaan -->
    <section v-else class="grid gap-4">
      <div class="grid gap-3 sm:flex sm:flex-wrap sm:items-center sm:justify-between">
        <h2 class="text-xl">Pilih paket</h2>
        <p class="text-sm text-muted">Langganan workspace dibayar per 6 bulan. Kartu fisik dipesan terpisah.</p>
      </div>
      <p class="text-xs text-muted">✓ termasuk · <span class="line-through">dicoret</span> = tidak termasuk di paket ini.</p>
      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <article
          v-for="p in b.plans" :key="p.key"
          :class="['grid content-start gap-5 rounded-lg border bg-surface p-5 sm:p-6', p.key === current?.key ? 'border-accent' : 'border-line']"
        >
          <div class="flex items-center justify-between gap-2">
            <h3 class="font-display text-xl font-bold">{{ p.name }}</h3>
            <AppBadge v-if="p.key === current?.key" tone="ok">Paket saat ini</AppBadge>
          </div>
          <p>
            <span class="font-display text-[34px] leading-none font-bold">{{ p.free ? 'Gratis' : rupiah(price(p)) }}</span>
            <span v-if="!p.free" class="text-muted"> /{{ CYCLE[cycle][1] }}</span>
          </p>
          <ul class="grid gap-2 text-sm">
            <li v-for="c in p.compare" :key="c.label" class="flex items-start gap-2">
              <component :is="c.value === false ? X : Check" :class="['mt-0.5 size-4 flex-none', c.value === false ? 'text-muted' : 'text-ok']" aria-hidden="true" />
              <span :class="c.value === false ? 'text-muted line-through' : ''">{{ c.label }}<template v-if="typeof c.value === 'string'">: <strong>{{ c.value }}</strong></template></span>
            </li>
          </ul>
          <AppButton v-if="cta(p) && canManage" :variant="p.key === current?.key ? 'secondary' : 'primary'" block @click="choosing = p">{{ cta(p) }} <ArrowRight class="size-5" /></AppButton>
        </article>
        <!-- paket custom: jumlah kartu & harga disepakati dengan sales -->
        <article class="grid content-start gap-5 rounded-lg border border-line bg-surface p-5 sm:p-6">
          <h3 class="text-xl">Custom</h3>
          <div class="grid gap-1">
            <span class="font-display text-2xl leading-tight">Sesuai kebutuhan</span>
            <span class="text-sm text-muted">harga & jumlah kartu disepakati dengan sales</span>
          </div>
          <ul class="grid gap-3 text-sm">
            <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 flex-none text-ok" aria-hidden="true" /> Jumlah kartu aktif sesuai kebutuhan</li>
            <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 flex-none text-ok" aria-hidden="true" /> Harga disepakati langsung dengan tim sales</li>
          </ul>
          <AppButton v-if="salesUrl" variant="secondary" block :href="salesUrl" target="_blank" rel="noopener">Hubungi sales <ArrowRight class="size-5" /></AppButton>
        </article>
      </div>
      <p class="flex items-center gap-2 text-sm text-muted"><Lock class="size-4" /> <template v-if="gateway">Pembayaran aman lewat {{ gateway.simulator ? 'gateway simulasi (mode pengembangan)' : gateway.name }}.</template><template v-else>Pembayaran online sedang disiapkan.</template></p>
    </section>

    <!-- riwayat invoice -->
    <section class="grid gap-3">
      <h2 class="text-xl">Riwayat pembelian kartu</h2>
      <ul v-if="receipts?.length" class="grid gap-2">
        <li v-for="x in receipts" :key="x.id" class="flex flex-wrap items-center gap-3 rounded-md border border-line bg-surface px-4 py-3 text-sm">
          <RouterLink :to="`/receipts/${x.id}`" class="font-mono">{{ x.number }}</RouterLink>
          <span class="min-w-0 flex-1 truncate">{{ x.item }} · {{ x.card }}</span>
          <span class="font-mono">{{ rupiah(x.amount) }}</span>
          <span class="font-mono text-muted">{{ dateTime(x.paid_at) }}</span>
        </li>
      </ul>
      <p v-else class="text-sm text-muted">Belum ada pembelian kartu.</p>
    </section>

    <section class="grid gap-3">
      <h2 class="text-xl">Riwayat tagihan</h2>
      <DataTable
        :columns="COLUMNS" :rows="invoices.rows.value" :meta="invoices.meta.value" :sort="invoices.sort.value" :loading="invoices.loading.value"
        empty-text="Belum ada tagihan." @sort="invoices.toggleSort" @page="invoices.goto" @per-page="invoices.setPerPage"
      >
        <template #cell-number="{ row }"><RouterLink :to="`/billing/invoices/${row.id}`" class="font-mono">{{ row.number }}</RouterLink></template>
        <template #cell-plan="{ row }">{{ row.plan }}<template v-if="row.cycle"> · {{ cycleLabel(row.cycle) }}</template></template>
        <template #cell-total="{ row }"><span class="font-mono">{{ rupiah(row.total) }}</span></template>
        <template #cell-status="{ row }"><AppBadge :tone="rowState(row)[0]">{{ rowState(row)[1] }}</AppBadge></template>
        <template #cell-deadline="{ row }">
          <span v-if="rowState(row)[2] !== null" class="font-mono text-sm" :class="rowState(row)[2] < 300 ? 'text-warn' : ''" aria-live="off">{{ clock(rowState(row)[2]) }}</span>
          <span v-else-if="rowState(row)[1] === 'Kedaluwarsa' && row.expires_at" class="font-mono text-sm text-muted">Berakhir {{ dateTime(row.expires_at) }}</span>
          <span v-else class="text-muted">—</span>
        </template>
        <template #cell-created_at="{ row }"><span class="font-mono text-sm">{{ dateTime(row.issued_at) }}</span></template>
      </DataTable>
    </section>
  </template>

  <!-- ringkasan checkout -->
  <AppModal v-if="choosing" :title="`Checkout ${choosing.name}`" description="Periksa ringkasan, lalu lanjut ke halaman pembayaran aman." @close="choosing = null">
    <AppSegmented v-if="choosing.cycles.length > 1" v-model="cycle" label="Periode" :options="cycleOptions(choosing.cycles)" />
    <dl class="grid gap-2 rounded-md bg-surface-2 p-4 text-sm">
      <div class="flex justify-between gap-3"><dt>Paket {{ choosing.name }} · {{ cycleLabel(cycle) }}</dt><dd class="font-mono">{{ rupiah(price(choosing)) }}</dd></div>
      <div v-if="cycle === 'yearly' && choosing.yearly_saving" class="flex justify-between gap-3 text-ok"><dt>Sudah hemat dibanding {{ choosing.price_quarterly ? '4 × per 3 bulan' : 'bulanan' }}</dt><dd class="font-mono">{{ rupiah(choosing.yearly_saving) }}</dd></div>
      <div class="flex justify-between gap-3 text-muted"><dt>Masa aktif</dt><dd>{{ cycleLabel(cycle) }}</dd></div>
      <div v-if="voucher" class="flex justify-between gap-3 text-ok"><dt>Voucher {{ voucher.code }}</dt><dd class="font-mono">−{{ rupiah(voucher.discount) }}</dd></div>
      <div class="flex justify-between gap-3 border-t border-line pt-2 text-base font-semibold"><dt>Total</dt><dd class="font-display text-xl">{{ rupiah(total) }}</dd></div>
    </dl>
    <p v-if="periodNote" class="text-sm text-muted">{{ periodNote }}</p>
    <form class="grid gap-1" @submit.prevent="applyVoucher">
      <label for="voucher-code" class="label">Kode voucher (opsional)</label>
      <div class="flex gap-2">
        <AppInput id="voucher-code" v-model="voucherCode" code maxlength="32" placeholder="mis. LAUNCH25" :invalid="!!voucherError" class="uppercase" />
        <AppButton type="submit" variant="secondary">Pakai</AppButton>
      </div>
      <p v-if="voucherError" class="text-sm text-danger" role="alert">{{ voucherError }}</p>
      <p v-else-if="voucher?.description" class="text-sm text-muted">{{ voucher.description }}</p>
    </form>
    <div class="grid gap-2">
      <span class="label">Metode pembayaran</span>
      <p v-if="gateway" class="flex items-center gap-3 text-sm"><QrCode class="size-5 flex-none text-accent-text" /> {{ gateway.method }}</p>
      <p v-else class="text-sm text-warn">Pembayaran online belum tersedia. Silakan coba lagi nanti atau hubungi kami.</p>
    </div>
    <p class="flex items-start gap-2 text-xs text-muted"><CircleCheck class="mt-0.5 size-4 flex-none text-ok" /> Paket langsung aktif setelah pembayaran terkonfirmasi{{ choosing.key === current?.key ? ' dan periode diperpanjang dari tanggal berakhir saat ini' : '' }}. Tagihan berlaku 24 jam.</p>
    <template #footer>
      <AppButton variant="secondary" @click="choosing = null">Batal</AppButton>
      <AppButton :loading="busy" @click="pay"><Smartphone class="size-5" /> {{ total > 0 ? `Bayar ${rupiah(total)}` : 'Aktifkan gratis' }}</AppButton>
    </template>
  </AppModal>

  <AppModal v-if="cancelling" size="sm" title="Hentikan langganan?" :description="`Fitur ${sub?.plan} tetap aktif sampai ${date(sub?.current_period_end)}, lalu ${b?.company ? 'dashboard workspace terkunci sampai diperpanjang' : 'workspace kembali ke paket gratis'}. Data Anda tidak dihapus.`" @close="cancelling = false">
    <template #footer>
      <AppButton variant="secondary" @click="cancelling = false">Tetap berlangganan</AppButton>
      <AppButton variant="danger" :loading="busy" @click="toggleCancel(false)">Hentikan di akhir periode</AppButton>
    </template>
  </AppModal>
</template>
