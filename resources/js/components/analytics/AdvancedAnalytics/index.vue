<script setup>
import AppDatePicker from '@/components/ui/AppDatePicker/index.vue'
// Analitik lanjutan (Pro+): sumber kunjungan (NFC / QR / tautan / langsung), UTM, kota, perangkat, dan klik per
// tombol/blok. Data dari ringkasan harian server (card_daily_dims), difilter rentang tanggal di server; unduh CSV.
// Paket lain: penjelasan singkat + "Buka di paket Pro+".
import { computed, ref, watch } from 'vue'
import { Download, MousePointerClick, Sparkles } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import BarList from '@/components/charts/BarList/index.vue'
import KpiCard from '@/components/common/KpiCard/index.vue'
import MiniChart from '@/components/common/MiniChart/index.vue'
import PlanLock from '@/components/billing/PlanLock/index.vue'
import { analyticsApi } from '@/api/workspace'
import { download } from '@/api/client'
import { num } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const CHANNELS = { nfc: 'Tap NFC', qr: 'Scan QR', link: 'Tautan dibagikan', code: 'Kode pendek', app: 'Mode Reader', direct: 'Langsung' }
const DEVICES = { ios: 'iPhone / iPad', android: 'Android', desktop: 'Desktop', other: 'Lainnya' }
const TYPES = { button: 'Tombol', image: 'Gambar', map: 'Peta', grid: 'Grid', social: 'Media sosial', product: 'Produk', contact: 'Kontak' }

const auth = useAuthStore()
const toast = useToastStore()
const lock = computed(() => (auth.workspace?.locked && 'advanced_analytics' in auth.workspace.locked ? (auth.workspace.locked.advanced_analytics ?? { name: 'Pro+' }) : null))

const wib = (d) => new Date(d.getTime() + 7 * 3600_000).toISOString().slice(0, 10)
const today = wib(new Date())
const filters = ref({ from: wib(new Date(Date.now() - 29 * 86400_000)), to: today, card: 'all' })
const params = () => ({ ...filters.value, card: filters.value.card === 'all' ? '' : filters.value.card })
const data = ref(null)
const failed = ref(null)
const exporting = ref(false)

async function load() {
  if (lock.value) return
  failed.value = null
  try {
    data.value = (await analyticsApi.advanced(params())).data
  } catch (e) {
    failed.value = e.message
  }
}
watch(filters, load, { deep: true, immediate: true })

const bars = (obj, fmt = (k) => k) => Object.entries(obj ?? {}).map(([k, v]) => ({ label: fmt(k), value: v }))
const cardOptions = computed(() => [{ value: 'all', label: 'Semua kartu' }, ...(data.value?.cards ?? []).map((c) => ({ value: c.token, label: c.label }))])
const utm = computed(() => [
  { title: 'utm_source', items: bars(data.value?.utm_source) },
  { title: 'utm_medium', items: bars(data.value?.utm_medium) },
  { title: 'utm_campaign', items: bars(data.value?.utm_campaign) },
])
const rate = computed(() => (data.value?.totals.visits ? Math.round((data.value.totals.clicks / data.value.totals.visits) * 100) : 0))

async function exportCsv() {
  exporting.value = true
  try {
    await download(analyticsApi.advancedExportUrl(params()), 'analitik.csv')
  } catch (e) {
    toast.error(e.message)
  } finally {
    exporting.value = false
  }
}
</script>

<template>
  <section class="grid gap-4" aria-labelledby="adv-h">
    <div class="flex flex-wrap items-end justify-between gap-3 border-t border-line pt-6">
      <div class="grid gap-1">
        <h2 id="adv-h" class="flex items-center gap-2 text-xl font-semibold"><Sparkles class="size-5 text-accent-text" aria-hidden="true" /> Analitik lanjutan</h2>
        <p class="text-sm text-muted">Klik per tombol & blok, sumber kunjungan, kampanye UTM, kota, dan perangkat.</p>
      </div>
    </div>

    <div v-if="lock" class="grid gap-3 rounded-md border border-line bg-surface p-4 sm:p-5">
      <ul class="grid gap-2 text-sm sm:grid-cols-2">
        <li class="flex items-start gap-2"><MousePointerClick class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> Tombol, produk, dan ikon mana yang paling sering diklik</li>
        <li class="flex items-start gap-2"><MousePointerClick class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> Pengunjung datang dari tap NFC, QR, tautan, atau langsung</li>
        <li class="flex items-start gap-2"><MousePointerClick class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> Hasil kampanye lewat utm_source, utm_medium, utm_campaign</li>
        <li class="flex items-start gap-2"><MousePointerClick class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> Filter tanggal & unduh CSV</li>
      </ul>
      <PlanLock text="Analitik lanjutan" :unlock="lock" />
    </div>

    <template v-else>
      <form class="grid gap-3 sm:grid-cols-[repeat(3,minmax(0,1fr))_auto] sm:items-end" @submit.prevent>
        <AppField label="Dari tanggal"><AppDatePicker v-model="filters.from" type="date" :max="filters.to" /></AppField>
        <AppField label="Sampai tanggal"><AppDatePicker v-model="filters.to" type="date" :min="filters.from" :max="today" /></AppField>
        <AppField label="Kartu"><AppSelect v-model="filters.card" :options="cardOptions" :searchable="false" aria-label="Kartu" /></AppField>
        <AppButton variant="secondary" :loading="exporting" @click="exportCsv"><Download class="size-5" /> Unduh CSV</AppButton>
      </form>
      <p v-if="data && (data.from !== filters.from || data.to !== filters.to)" class="text-sm text-muted">
        Ditampilkan {{ data.from }} – {{ data.to }}<template v-if="data.retention_days"> (paket Anda menyimpan {{ data.retention_days }} hari)</template>.
      </p>
      <p v-if="failed" class="text-sm text-danger" role="alert">{{ failed }}</p>

      <AppSkeleton v-if="!data" class="!h-56" />
      <template v-else>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
          <KpiCard label="Kunjungan" :value="num(data.totals.visits)" />
          <KpiCard label="Klik tautan & blok" :value="num(data.totals.clicks)" />
          <KpiCard label="Klik per kunjungan" :value="`${rate}%`" class="max-lg:col-span-2" />
        </div>

        <AppPanel title="Kunjungan & klik per hari">
          <template #actions>
            <span class="flex items-center gap-2 text-sm text-muted">
              <span class="size-3 rounded-sm bg-accent"></span>Kunjungan
              <span class="size-3 rounded-sm border border-muted"></span>Klik
            </span>
          </template>
          <MiniChart :series="data.series" second-key="clicks" label="Kunjungan dan klik per hari" />
        </AppPanel>

        <AppPanel title="Klik per tombol & blok">
          <p v-if="!data.clicks.length" class="py-6 text-center text-sm text-muted">Belum ada klik pada periode ini.</p>
          <ol v-else class="grid">
            <li v-for="c in data.clicks" :key="c.target" class="flex items-center justify-between gap-3 border-b border-line py-3 last:border-b-0">
              <span class="grid min-w-0">
                <span class="truncate font-medium">{{ c.label }}</span>
                <span class="text-xs text-muted">{{ TYPES[c.type] ?? 'Blok dihapus' }}</span>
              </span>
              <span class="num flex-none">{{ num(c.n) }}</span>
            </li>
          </ol>
        </AppPanel>

        <div class="grid gap-4 md:grid-cols-2">
          <AppPanel title="Sumber kunjungan"><BarList :items="bars(data.channels, (k) => CHANNELS[k] ?? k)" label="Sumber kunjungan" /></AppPanel>
          <AppPanel title="Perangkat"><BarList :items="bars(data.devices, (k) => DEVICES[k] ?? k)" label="Perangkat" /></AppPanel>
          <AppPanel title="Kota"><BarList :items="bars(data.cities)" label="Kota" empty="Belum ada data kota (butuh header lokasi dari CDN)." /></AppPanel>
          <AppPanel title="Kampanye (UTM)">
            <div class="grid gap-5">
              <div v-for="g in utm" :key="g.title" class="grid gap-2">
                <span class="label">{{ g.title }}</span>
                <BarList :items="g.items" :label="g.title" empty="Belum ada." />
              </div>
              <p class="text-sm text-muted">Tambahkan <span class="font-mono">?utm_source=instagram&amp;utm_campaign=promo</span> di tautan kartu yang Anda bagikan.</p>
            </div>
          </AppPanel>
        </div>
      </template>
    </template>
  </section>
</template>
