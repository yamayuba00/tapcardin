<script setup>
// Unduh laporan dashboard lead: XLSX (ringkasan + grafik + daftar lead) atau CSV (daftar lead), rentang tanggal maks. 2 bulan.
// Dikerjakan job di antrean `exports` (worker sendiri); jendela ini memeriksa status tiap 2 dtk, lalu mengunduh otomatis.
// Menutup jendela tidak membatalkan laporan — tetap ada di daftar "Laporan terakhir" selama 24 jam.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Download, FileSpreadsheet, FileText } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppDatePicker from '@/components/ui/AppDatePicker/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppModal from '@/components/ui/AppModal/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import { download } from '@/api/client'
import { leadsApi } from '@/api/workspace'
import { bytesLabel, presets, rangeError } from '@/lib/exportRange'
import { useToastStore } from '@/stores/toast'

const emit = defineEmits(['close'])
const toast = useToastStore()
const FORMATS = [{ value: 'xlsx', label: 'Excel (.xlsx)' }, { value: 'csv', label: 'CSV' }]
const PRESETS = presets()
const format = ref('xlsx')
const from = ref(PRESETS[1].from)
const to = ref(PRESETS[1].to)
const recent = ref([])
const busy = ref(false)
const waiting = ref(null) // export yang sedang dipantau
const message = ref('')
let timer = null
let polls = 0

const error = computed(() => rangeError(from.value, to.value))
const active = computed(() => (waiting.value && ['queued', 'running'].includes(waiting.value.status)) || recent.value.some((e) => ['queued', 'running'].includes(e.status)))
const STATUS = { queued: ['info', 'Antre'], running: ['info', 'Diproses'], ready: ['ok', 'Siap'], failed: ['danger', 'Gagal'], expired: ['muted', 'Kedaluwarsa'] }
const day = (s) => (s ? new Date(`${s}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '')

async function refresh() {
  try {
    recent.value = (await leadsApi.dashboardExports()).data
  } catch { /* abaikan: daftar hanya pelengkap */ }
}
onMounted(async () => {
  await refresh()
  const running = recent.value.find((e) => ['queued', 'running'].includes(e.status))
  if (running) track(running)
})
onBeforeUnmount(() => clearTimeout(timer))

async function submit() {
  if (error.value || busy.value) return
  busy.value = true
  message.value = ''
  try {
    const { data } = await leadsApi.exportDashboard({ format: format.value, from: from.value, to: to.value })
    track(data)
    refresh()
  } catch (e) {
    message.value = e.fields ? Object.values(e.fields).flat()[0] ?? e.message : e.message
  } finally {
    busy.value = false
  }
}

/** Pantau sampai selesai (maks. ±4 menit); langsung unduh bila siap. */
function track(e) {
  waiting.value = e
  polls = 0
  clearTimeout(timer)
  const tick = async () => {
    polls++
    await refresh()
    const cur = recent.value.find((x) => x.id === e.id) ?? e
    waiting.value = cur
    if (cur.status === 'ready') return save(cur, true)
    if (cur.status === 'failed') return (message.value = cur.error || 'Laporan gagal dibuat.')
    if (polls < 120) timer = setTimeout(tick, 2000)
    else message.value = 'Laporan belum selesai. Buka lagi jendela ini nanti — laporan tetap diproses.'
  }
  timer = setTimeout(tick, 1200)
}

async function save(e, auto = false) {
  try {
    await download(e.download_url, `ringkasan-lead.${e.format}`)
    if (auto) toast.ok('Laporan diunduh.')
  } catch (err) {
    toast.error(err.message)
  }
}
function pick(p) { from.value = p.from; to.value = p.to }
</script>

<template>
  <AppModal title="Unduh laporan" description="Pilih format dan rentang tanggal. Laporan dibuat di latar dan diunduh otomatis begitu siap." @close="emit('close')">
    <form id="export-form" class="grid gap-5" @submit.prevent="submit">
      <AppField label="Format" :hint="format === 'xlsx' ? 'Sheet: Ringkasan, Lead per hari, tiap grafik, dan Daftar lead.' : 'Hanya daftar lead (satu tabel), cocok untuk diimpor ke sistem lain.'">
        <AppSegmented v-model="format" label="Format laporan" :options="FORMATS" />
      </AppField>

      <div class="grid gap-2">
        <span class="text-sm font-medium text-muted">Rentang tanggal (maks. 2 bulan)</span>
        <div class="grid gap-2 sm:grid-cols-2">
          <AppDatePicker v-model="from" type="date" :max="to" :clearable="false" placeholder="Dari tanggal" aria-label="Dari tanggal" />
          <AppDatePicker v-model="to" type="date" :min="from" :clearable="false" placeholder="Sampai tanggal" aria-label="Sampai tanggal" />
        </div>
        <div class="flex flex-wrap gap-1.5">
          <button v-for="p in PRESETS" :key="p.label" type="button" class="min-h-8 cursor-pointer rounded-full border border-line px-3 text-sm text-muted hover:bg-surface-2 hover:text-fg" @click="pick(p)">{{ p.label }}</button>
        </div>
        <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
      </div>

      <p v-if="message" class="rounded-md border border-line-strong bg-surface-2 px-3 py-2 text-sm" role="alert">{{ message }}</p>
      <p v-if="waiting && ['queued', 'running'].includes(waiting.status)" class="flex items-center gap-2 text-sm text-muted" aria-live="polite">
        <span class="live-dot" aria-hidden="true"></span> {{ waiting.status === 'queued' ? 'Menunggu giliran di antrean laporan…' : 'Menyusun laporan…' }} Anda boleh menutup jendela ini.
      </p>
    </form>

    <div v-if="recent.length" class="mt-6 grid gap-2 border-t border-line pt-4">
      <h3 class="text-sm font-semibold">Laporan terakhir (disimpan 24 jam)</h3>
      <ul class="grid">
        <li v-for="e in recent" :key="e.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-line py-2 last:border-b-0">
          <component :is="e.format === 'csv' ? FileText : FileSpreadsheet" class="size-5 flex-none text-muted" aria-hidden="true" />
          <span class="min-w-0 flex-1 text-sm">
            <span class="block font-medium">{{ day(e.from) }} – {{ day(e.to) }}</span>
            <span class="block text-xs text-muted">{{ e.format.toUpperCase() }}<template v-if="e.rows != null"> · {{ e.rows.toLocaleString('id-ID') }} lead</template><template v-if="e.bytes"> · {{ bytesLabel(e.bytes) }}</template></span>
          </span>
          <AppBadge :tone="STATUS[e.status]?.[0] ?? 'muted'">{{ STATUS[e.status]?.[1] ?? e.status }}</AppBadge>
          <AppButton v-if="e.download_url" variant="secondary" aria-label="Unduh ulang" @click="save(e)"><Download class="size-4" aria-hidden="true" /> Unduh</AppButton>
        </li>
      </ul>
    </div>

    <template #footer>
      <AppButton variant="secondary" @click="emit('close')">Tutup</AppButton>
      <AppButton type="submit" form="export-form" :loading="busy" :disabled="!!error || active">{{ active ? 'Sedang diproses…' : 'Buat & unduh laporan' }}</AppButton>
    </template>
  </AppModal>
</template>
