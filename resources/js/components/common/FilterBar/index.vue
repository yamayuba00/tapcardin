<script setup>
// Bilah filter seragam untuk semua daftar: pencarian, pilihan utama di baris, "Filter" lanjutan (panel lipat) dengan
// jumlah filter aktif, rentang tanggal + preset, chip filter aktif yang bisa dicabut satu per satu, dan "Hapus semua".
// Bekerja langsung pada objek `filters` dari usePagedList (tersinkron ke URL) — tidak ada state ganda.
//
// fields: [{ key, label, type: 'select'|'multi'|'segmented'|'range'|'toggle'|'text', options?, placeholder?, primary?, default?,
//            fromKey?, toKey? (range), searchable?, hint? }]
//   - select/segmented: nilai string ('' = semua); multi: string dipisah koma (sama dengan format API); toggle: '1' | ''
//   - range: dua kunci (fromKey/toKey, format YYYY-MM-DD)
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { Bookmark, ListFilter, Search, X } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppDatePicker from '@/components/ui/AppDatePicker/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'

const props = defineProps({
  filters: { type: Object, required: true },
  fields: { type: Array, default: () => [] },
  searchKey: { type: String, default: 'q' },
  searchPlaceholder: { type: String, default: 'Cari…' },
  noSearch: Boolean,
  count: { type: Number, default: null }, // jumlah hasil (opsional, ditampilkan di samping)
  viewsKey: { type: String, default: '' }, // bila diisi: pengguna bisa menyimpan kombinasi filter sebagai "tampilan" (disimpan di peramban ini)
})
const emit = defineEmits(['search'])

const pad = (n) => String(n).padStart(2, '0')
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const PRESETS = [
  { label: 'Hari ini', range: () => [new Date(), new Date()] },
  { label: '7 hari', range: () => [new Date(Date.now() - 6 * 864e5), new Date()] },
  { label: '30 hari', range: () => [new Date(Date.now() - 29 * 864e5), new Date()] },
  { label: 'Bulan ini', range: () => [new Date(new Date().getFullYear(), new Date().getMonth(), 1), new Date()] },
  { label: 'Bulan lalu', range: () => [new Date(new Date().getFullYear(), new Date().getMonth() - 1, 1), new Date(new Date().getFullYear(), new Date().getMonth(), 0)] },
]

const primary = computed(() => props.fields.filter((f) => f.primary))
const advanced = computed(() => props.fields.filter((f) => !f.primary))
const keysOf = (f) => (f.type === 'range' ? [f.fromKey, f.toKey] : [f.key])
const val = (f) => props.filters[f.key] ?? ''
const isOn = (f) => keysOf(f).some((k) => (props.filters[k] ?? '') !== (f.default ?? ''))
const opts = (f) => (f.options ?? []).filter((o) => o.value !== '')
const csv = (f) => String(val(f)).split(',').filter(Boolean)
const setCsv = (f, arr) => (props.filters[f.key] = arr.join(','))
const labelOf = (f, v) => f.options?.find((o) => String(o.value) === String(v))?.label ?? v
const fmt = (s) => (s ? new Date(`${s}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '')

const chips = computed(() => props.fields.filter(isOn).map((f) => ({
  f,
  text: f.type === 'range' ? [fmt(props.filters[f.fromKey]) || '…', fmt(props.filters[f.toKey]) || '…'].join(' – ')
    : f.type === 'multi' ? csv(f).map((v) => labelOf(f, v)).join(', ')
      : f.type === 'toggle' ? 'Ya' : labelOf(f, val(f)),
})))
const advancedActive = computed(() => advanced.value.filter(isOn).length)
const open = ref(advancedActive.value > 0)

function clearField(f) {
  keysOf(f).forEach((k) => (props.filters[k] = f.default ?? ''))
}
function resetAll() {
  props.fields.forEach(clearField)
  props.filters[props.searchKey] = ''
  emit('search')
}
const hasAny = computed(() => chips.value.length > 0 || (!props.noSearch && !!props.filters[props.searchKey]))

// ── Tampilan tersimpan (localStorage per halaman) ──
const storeKey = computed(() => `tapcard:views:${props.viewsKey}`)
const views = ref([])
try { views.value = props.viewsKey ? JSON.parse(localStorage.getItem(storeKey.value) || '[]') : [] } catch { views.value = [] }
const persist = () => { try { localStorage.setItem(storeKey.value, JSON.stringify(views.value)) } catch { /* penyimpanan diblokir: tampilan hanya berlaku di sesi ini */ } }
const allKeys = computed(() => [...(props.noSearch ? [] : [props.searchKey]), ...props.fields.flatMap(keysOf)])
const naming = ref(false)
const viewName = ref('')
function saveView() {
  const name = viewName.value.trim().slice(0, 30)
  if (!name) return
  const values = Object.fromEntries(allKeys.value.map((k) => [k, props.filters[k] ?? '']))
  views.value = [...views.value.filter((v) => v.name !== name), { name, values }].slice(-12)
  persist()
  naming.value = false
  viewName.value = ''
}
function applyView(v) {
  allKeys.value.forEach((k) => (props.filters[k] = v.values[k] ?? ''))
  open.value = advanced.value.some(isOn)
  emit('search')
}
function dropView(v) {
  views.value = views.value.filter((x) => x.name !== v.name)
  persist()
}

let t
const typed = () => { clearTimeout(t); t = setTimeout(() => emit('search'), 350) }
onBeforeUnmount(() => clearTimeout(t))
watch(advancedActive, (n) => { if (n && !open.value) open.value = true })
function preset(f, p) {
  const [a, b] = p.range()
  props.filters[f.fromKey] = ymd(a)
  props.filters[f.toKey] = ymd(b)
}
</script>

<template>
  <div class="grid gap-3" role="search">
    <div class="flex flex-wrap items-center gap-2">
      <div v-if="!noSearch" class="relative min-w-0 flex-1 basis-56 sm:max-w-sm">
        <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
        <input
          v-model="filters[searchKey]" type="search" :placeholder="searchPlaceholder" :aria-label="searchPlaceholder" autocomplete="off"
          class="min-h-12 w-full rounded-md border border-line-strong bg-surface py-3 pr-4 pl-10 text-base text-fg placeholder:text-muted focus-visible:border-accent focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:outline-none"
          @input="typed" @keydown.enter="clearTimeout(t); emit('search')"
        />
      </div>

      <template v-for="f in primary" :key="f.key">
        <AppSegmented v-if="f.type === 'segmented'" v-model="filters[f.key]" :options="f.options" :label="f.label" />
        <AppSelect v-else-if="f.type === 'select'" v-model="filters[f.key]" clearable :options="opts(f)" :placeholder="f.placeholder || f.label" :searchable="f.searchable" :aria-label="f.label" class="sm:!w-auto sm:min-w-44" />
        <AppSelect v-else-if="f.type === 'multi'" :model-value="csv(f)" multiple :options="opts(f)" :placeholder="f.placeholder || f.label" :searchable="f.searchable" :aria-label="f.label" class="sm:!w-auto sm:min-w-44" @update:model-value="setCsv(f, $event)" />
      </template>

      <AppButton v-if="advanced.length" variant="secondary" :aria-expanded="open" aria-controls="filter-panel" @click="open = !open">
        <ListFilter class="size-5" aria-hidden="true" /> Filter
        <span v-if="advancedActive" class="grid min-w-5 place-items-center rounded-full bg-accent px-1.5 font-mono text-xs text-accent-ink">{{ advancedActive }}</span>
      </AppButton>
      <span v-if="count !== null" class="ml-auto text-sm text-muted" aria-live="polite">{{ count.toLocaleString('id-ID') }} hasil</span>
    </div>

    <div v-if="open && advanced.length" id="filter-panel" class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="f in advanced" :key="f.key" :class="['grid content-start gap-2', f.type === 'range' && 'sm:col-span-2']">
        <span class="text-sm font-medium text-muted">{{ f.label }}</span>
        <AppSegmented v-if="f.type === 'segmented'" v-model="filters[f.key]" :options="f.options" :label="f.label" />
        <AppSelect v-else-if="f.type === 'select'" v-model="filters[f.key]" clearable :options="opts(f)" :placeholder="f.placeholder || 'Semua'" :searchable="f.searchable" :aria-label="f.label" />
        <AppSelect v-else-if="f.type === 'multi'" :model-value="csv(f)" multiple :options="opts(f)" :placeholder="f.placeholder || 'Semua'" :searchable="f.searchable" :aria-label="f.label" @update:model-value="setCsv(f, $event)" />
        <AppInput v-else-if="f.type === 'text'" v-model="filters[f.key]" :placeholder="f.placeholder" :aria-label="f.label" @keydown.enter="emit('search')" @change="emit('search')" />
        <AppToggle v-else-if="f.type === 'toggle'" :model-value="!!val(f)" @update:model-value="filters[f.key] = $event ? '1' : ''">{{ f.hint || 'Aktifkan' }}</AppToggle>
        <template v-else-if="f.type === 'range'">
          <div class="grid gap-2 sm:grid-cols-2">
            <AppDatePicker v-model="filters[f.fromKey]" type="date" :max="filters[f.toKey]" placeholder="Dari tanggal" aria-label="Dari tanggal" />
            <AppDatePicker v-model="filters[f.toKey]" type="date" :min="filters[f.fromKey]" placeholder="Sampai tanggal" aria-label="Sampai tanggal" />
          </div>
          <div class="flex flex-wrap gap-1.5">
            <button v-for="p in PRESETS" :key="p.label" type="button" class="min-h-8 cursor-pointer rounded-full border border-line px-3 text-sm text-muted hover:bg-surface-2 hover:text-fg" @click="preset(f, p)">{{ p.label }}</button>
          </div>
        </template>
        <span v-if="f.hint && f.type !== 'toggle'" class="text-xs text-muted">{{ f.hint }}</span>
      </div>
    </div>

    <div v-if="viewsKey && (views.length || hasAny)" class="flex flex-wrap items-center gap-2" aria-label="Tampilan tersimpan">
      <Bookmark class="size-4 text-muted" aria-hidden="true" />
      <span v-for="v in views" :key="v.name" class="inline-flex items-center rounded-full border border-line py-0.5 pr-1 pl-3 text-sm">
        <button type="button" class="cursor-pointer hover:underline" @click="applyView(v)">{{ v.name }}</button>
        <button type="button" class="ml-1 grid size-6 cursor-pointer place-items-center rounded-full text-muted hover:bg-surface-2 hover:text-fg" :aria-label="`Hapus tampilan ${v.name}`" @click="dropView(v)"><X class="size-3.5" /></button>
      </span>
      <form v-if="naming" class="flex items-center gap-1" @submit.prevent="saveView">
        <input v-model="viewName" maxlength="30" placeholder="Nama tampilan" aria-label="Nama tampilan" autofocus class="h-8 w-40 rounded-sm border border-line-strong bg-surface px-2 text-sm text-fg focus-visible:border-accent focus-visible:outline-none" @keydown.esc="naming = false" />
        <button type="submit" class="min-h-8 cursor-pointer rounded-sm bg-accent px-3 text-sm font-semibold text-accent-ink disabled:opacity-50" :disabled="!viewName.trim()">Simpan</button>
      </form>
      <button v-else-if="hasAny" type="button" class="min-h-8 cursor-pointer rounded-sm px-2 text-sm font-medium text-accent-text hover:underline" @click="naming = true">Simpan sebagai tampilan</button>
    </div>

    <div v-if="hasAny" class="flex flex-wrap items-center gap-2" aria-label="Filter aktif">
      <span v-for="c in chips" :key="c.f.key" class="inline-flex max-w-full items-center gap-1 rounded-full bg-surface-2 py-1 pr-1 pl-3 text-sm">
        <span class="text-muted">{{ c.f.label }}:</span><span class="truncate font-medium">{{ c.text }}</span>
        <button type="button" class="grid size-6 flex-none cursor-pointer place-items-center rounded-full text-muted hover:bg-line hover:text-fg" :aria-label="`Hapus filter ${c.f.label}`" @click="clearField(c.f)"><X class="size-3.5" /></button>
      </span>
      <button type="button" class="min-h-8 cursor-pointer rounded-sm px-2 text-sm font-medium text-accent-text hover:underline" @click="resetAll">Hapus semua</button>
    </div>
  </div>
</template>
