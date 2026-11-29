<script setup>
// Daftar ringkas blok halaman bio: satu baris per blok (ikon, nama, ringkasan isi, tampil/sembunyi, hapus, pegangan seret).
// Urutan bisa diubah dengan seret ATAU lewat menu baris (Naikkan / Turunkan) agar tetap bisa dengan keyboard.
import { ref } from 'vue'
import { ArrowDown, ArrowUp, Clock, CopyPlus, Eye, EyeOff, GripVertical, Trash2 } from 'lucide-vue-next'
import AppMenu from '@/components/ui/AppMenu/index.vue'
import BlockIcon from '@/components/bio/BlockIcon/index.vue'
import { BLOCK_META, SINGLE, scheduleLabel, scheduleState } from '@/lib/bioBlocks'

const SCHEDULE = { upcoming: 'Belum tampil', live: 'Sedang tampil', ended: 'Sudah berakhir' }

const props = defineProps({
  blocks: { type: Array, required: true },
  selected: { type: String, default: null },
  errors: { type: Array, default: () => [] }, // indeks blok yang punya galat validasi
  full: Boolean,
})
const emit = defineEmits(['select', 'toggle', 'remove', 'move', 'duplicate'])
const keyOf = (b) => b.id || b.key

/** Ringkasan isi satu blok (teks biasa) agar baris mudah dikenali. */
function summary(b) {
  const d = b.data ?? {}
  const first = (arr, k) => arr?.find?.((x) => String(x?.[k] ?? '').trim())?.[k]
  const n = (arr, noun) => (arr?.length ? `${arr.length} ${noun}` : '')
  return ({
    heading: d.text, text: d.title || d.body, button: d.label, form: d.label && `${d.label} · ${d.fields?.length ?? 0} pertanyaan`,
    grid: n(d.items, 'petak'), gallery: n(d.items, 'gambar'), image: d.alt || (d.image ? 'Gambar' : ''), video: d.url, map: d.address,
    social: n(d.items?.filter((i) => i.value), 'tautan'), product: first(d.items, 'name') && n(d.items, 'produk'),
    faq: first(d.items, 'q'), testimonial: first(d.items, 'name'), countdown: d.label || d.target?.replace('T', ' '), save_contact: d.label,
    divider: d.style === 'space' ? 'Jarak kosong' : 'Garis', contacts: 'Daftar kontak profil',
  })[b.type] || 'Belum diisi'
}

const dragFrom = ref(null)
const over = ref(null)
function drop(i) {
  if (dragFrom.value !== null && dragFrom.value !== i) emit('move', { from: dragFrom.value, to: i })
  dragFrom.value = null
  over.value = null
}
const menu = (b, i) => [
  { label: 'Naikkan', icon: ArrowUp, disabled: i === 0, onSelect: () => emit('move', { from: i, to: i - 1 }) },
  { label: 'Turunkan', icon: ArrowDown, disabled: i === props.blocks.length - 1, onSelect: () => emit('move', { from: i, to: i + 1 }) },
  { label: 'Duplikat', icon: CopyPlus, disabled: props.full || SINGLE.includes(b.type), onSelect: () => emit('duplicate', i) },
  { label: 'Hapus', icon: Trash2, danger: true, onSelect: () => emit('remove', i) },
]
</script>

<template>
  <div class="grid gap-2">
    <p v-if="!blocks.length" class="rounded-md border border-dashed border-line-strong p-4 text-center text-sm text-muted">Belum ada blok. Tambahkan dari pustaka di bawah.</p>
    <ol class="grid gap-1.5" aria-label="Urutan blok">
      <li
        v-for="(b, i) in blocks"
        :key="keyOf(b)"
        :class="['flex min-w-0 items-center gap-0.5 rounded-md border bg-surface pr-0.5',
          selected === keyOf(b) ? 'border-accent outline-1 outline-accent' : errors.includes(i) ? 'border-danger' : 'border-line',
          over === i ? 'border-t-accent border-t-2' : '', b.is_visible ? '' : 'opacity-60']"
        draggable="true"
        @dragstart="(e) => { dragFrom = i; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(i)) }"
        @dragover.prevent="over = i"
        @dragleave="over = over === i ? null : over"
        @drop.prevent="drop(i)"
        @dragend="dragFrom = null; over = null"
      >
        <span class="grid h-12 w-5 flex-none cursor-grab place-items-center text-muted" aria-hidden="true" title="Seret untuk mengurutkan"><GripVertical class="size-4" /></span>
        <button type="button" class="flex min-h-12 min-w-0 flex-1 cursor-pointer items-center gap-2.5 py-1.5 text-left" :aria-pressed="selected === keyOf(b)" @click="emit('select', keyOf(b))">
          <BlockIcon :type="b.type" class="size-4 flex-none text-accent-text" />
          <span class="grid min-w-0">
            <span class="flex min-w-0 items-center gap-1.5">
              <span class="truncate text-sm font-semibold">{{ BLOCK_META[b.type]?.label ?? b.type }}</span>
              <Clock v-if="scheduleState(b)" :class="['size-3.5 flex-none', scheduleState(b) === 'live' ? 'text-ok' : 'text-warn']"
                :aria-label="`Terjadwal: ${SCHEDULE[scheduleState(b)]}, ${scheduleLabel(b)}`" role="img" />
            </span>
            <span :class="['truncate text-xs', errors.includes(i) ? 'text-danger' : 'text-muted']">{{ errors.includes(i) ? 'Perlu diperbaiki' : summary(b) }}</span>
          </span>
        </button>
        <button type="button" class="grid size-8 flex-none cursor-pointer place-items-center rounded-md text-muted hover:bg-surface-2 hover:text-fg"
          :aria-label="b.is_visible ? 'Sembunyikan blok' : 'Tampilkan blok'" :aria-pressed="!b.is_visible" :title="b.is_visible ? 'Sembunyikan' : 'Tampilkan'" @click="emit('toggle', i)">
          <component :is="b.is_visible ? Eye : EyeOff" class="size-4" />
        </button>
        <button type="button" class="grid size-8 flex-none cursor-pointer place-items-center rounded-md text-danger hover:bg-surface-2" aria-label="Hapus blok" title="Hapus" @click="emit('remove', i)">
          <Trash2 class="size-4" />
        </button>
        <AppMenu :items="menu(b, i)" :label="`Tindakan blok ${i + 1}`" class="[&>button]:!size-8" />
      </li>
    </ol>
  </div>
</template>
