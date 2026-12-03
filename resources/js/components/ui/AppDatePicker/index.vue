<script setup>
// Pemilih tanggal / tanggal-jam / jam kustom (pengganti <input type="date|datetime-local|time"> bawaan browser).
// Nilai sama persis dengan input bawaan: 'YYYY-MM-DD', 'YYYY-MM-DDTHH:mm', atau 'HH:mm' — jadi tidak ada perubahan di server.
// Kalender berbahasa Indonesia, pekan mulai Senin, tombol "Hari ini", min/max, keyboard (↑↓←→ Enter Esc), di ponsel jadi bottom sheet.
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { CalendarDays, ChevronLeft, ChevronRight, Clock, X } from 'lucide-vue-next'

defineOptions({ inheritAttrs: false })
const model = defineModel({ type: String, default: '' })
const props = defineProps({
  type: { type: String, default: 'date' }, // date | datetime | time
  min: { type: String, default: '' }, // 'YYYY-MM-DD'
  max: { type: String, default: '' },
  placeholder: String,
  clearable: { type: Boolean, default: true },
  invalid: Boolean,
  disabled: Boolean,
  compact: Boolean,
})

const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
const WEEK = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']
const pad = (n) => String(n).padStart(2, '0')
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const parseDay = (s) => (/^\d{4}-\d{2}-\d{2}/.test(s) ? new Date(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) : null)

const hasDate = computed(() => props.type !== 'time')
const hasTime = computed(() => props.type !== 'date')
const day = computed(() => (hasDate.value ? model.value.slice(0, 10) : ''))
const time = computed(() => (props.type === 'time' ? model.value : model.value.slice(11, 16)) || '')
const [hh, mm] = [computed(() => (/^\d{2}:\d{2}$/.test(time.value) ? +time.value.slice(0, 2) : null)), computed(() => (/^\d{2}:\d{2}$/.test(time.value) ? +time.value.slice(3) : null))]

const label = computed(() => {
  if (!model.value) return ''
  const d = parseDay(day.value)
  const dateText = d ? `${d.getDate()} ${MONTHS[d.getMonth()].slice(0, 3)} ${d.getFullYear()}` : ''
  return [dateText, hasTime.value && time.value ? time.value : ''].filter(Boolean).join(props.type === 'datetime' ? ', ' : '')
})

const open = ref(false)
const mobile = ref(false)
const pos = ref({})
const trigger = ref(null)
const panel = ref(null)
const view = ref(new Date()) // bulan yang ditampilkan
const focusDay = ref('')

const cells = computed(() => {
  const first = new Date(view.value.getFullYear(), view.value.getMonth(), 1)
  const start = new Date(first)
  start.setDate(1 - ((first.getDay() + 6) % 7))
  return Array.from({ length: 42 }, (_, i) => {
    const d = new Date(start)
    d.setDate(start.getDate() + i)
    const key = ymd(d)
    return { key, n: d.getDate(), out: d.getMonth() !== view.value.getMonth(), today: key === ymd(new Date()), off: !!((props.min && key < props.min.slice(0, 10)) || (props.max && key > props.max.slice(0, 10))) }
  })
})

function place() {
  const r = trigger.value?.getBoundingClientRect()
  if (!r) return
  mobile.value = window.innerWidth < 640
  if (mobile.value) return (pos.value = {})
  const w = 296
  const below = window.innerHeight - r.bottom
  const up = below < 400 && r.top > below
  pos.value = {
    width: `${w}px`,
    left: `${Math.max(8, Math.min(r.left, window.innerWidth - w - 8))}px`,
    ...(up ? { bottom: `${window.innerHeight - r.top + 6}px` } : { top: `${r.bottom + 6}px` }),
  }
}
async function show() {
  if (props.disabled || open.value) return
  view.value = parseDay(day.value) ?? new Date()
  focusDay.value = day.value || ymd(new Date())
  open.value = true
  place()
  await nextTick()
  panel.value?.querySelector('[data-focus="1"]')?.focus() ?? panel.value?.focus()
}
function hide(focus = true) {
  open.value = false
  if (focus) trigger.value?.focus()
}
function emitValue(d, t) {
  const date = d ?? ymd(new Date())
  const clock = t ?? (time.value || '09:00')
  model.value = props.type === 'date' ? date : props.type === 'time' ? clock : `${date}T${clock}`
}
function pickDay(c) {
  if (c.off) return
  emitValue(c.key, null)
  if (props.type === 'date') hide()
}
function pickTime(h, m) {
  emitValue(day.value || null, `${pad(h ?? hh.value ?? 9)}:${pad(m ?? mm.value ?? 0)}`)
}
function today() {
  if (props.type === 'time') {
    const n = new Date()
    return pickTime(n.getHours(), n.getMinutes())
  }
  const n = new Date()
  view.value = n
  emitValue(ymd(n), hasTime.value ? `${pad(n.getHours())}:${pad(Math.floor(n.getMinutes() / 5) * 5)}` : null)
  if (props.type === 'date') hide()
}
const clear = () => { model.value = ''; hide() }
const shift = (m) => (view.value = new Date(view.value.getFullYear(), view.value.getMonth() + m, 1))
const years = computed(() => Array.from({ length: 21 }, (_, i) => view.value.getFullYear() - 10 + i))

function onKey(e) {
  if (e.key === 'Escape') { e.preventDefault(); return hide() }
  const el = e.target.closest?.('[data-day]')
  if (!el) return
  const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key]
  if (!step) return
  e.preventDefault()
  const d = parseDay(el.dataset.day)
  d.setDate(d.getDate() + step)
  view.value = new Date(d.getFullYear(), d.getMonth(), 1)
  focusDay.value = ymd(d)
  nextTick(() => panel.value?.querySelector(`[data-day="${ymd(d)}"]`)?.focus())
}
const outside = (e) => { if (open.value && !panel.value?.contains(e.target) && !trigger.value?.contains(e.target)) hide(false) }
const reposition = () => open.value && place()
watch(open, (v) => {
  const fn = v ? 'addEventListener' : 'removeEventListener'
  document[fn]('pointerdown', outside, true)
  window[fn]('resize', reposition)
  window[fn]('scroll', reposition, true)
})
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', outside, true)
  window.removeEventListener('resize', reposition)
  window.removeEventListener('scroll', reposition, true)
})
const HOURS = Array.from({ length: 24 }, (_, i) => i)
const MINUTES = Array.from({ length: 12 }, (_, i) => i * 5)
</script>

<template>
  <button
    ref="trigger" type="button" v-bind="$attrs" :disabled="disabled" :aria-invalid="invalid || undefined" aria-haspopup="dialog" :aria-expanded="open"
    :class="[
      'relative flex w-full cursor-pointer items-center gap-2 rounded-md border bg-surface px-4 py-3 text-left text-base text-fg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-accent disabled:cursor-not-allowed disabled:opacity-60',
      compact ? 'min-h-10 !py-2 text-sm' : 'min-h-12',
      invalid ? 'border-danger' : 'border-line-strong focus-visible:border-accent',
    ]"
    @click="open ? hide(false) : show()"
  >
    <component :is="type === 'time' ? Clock : CalendarDays" class="size-4 flex-none text-muted" aria-hidden="true" />
    <span :class="['min-w-0 flex-1 truncate', !label && 'text-muted']">{{ label || placeholder || (type === 'time' ? 'Pilih jam' : type === 'datetime' ? 'Pilih tanggal & jam' : 'Pilih tanggal') }}</span>
    <span v-if="clearable && label && !disabled" role="button" tabindex="-1" class="grid size-6 flex-none cursor-pointer place-items-center rounded-sm text-muted hover:bg-surface-2 hover:text-fg" aria-label="Kosongkan" @click.stop="model = ''"><X class="size-4" /></span>
  </button>

  <Teleport to="body">
    <div v-if="open && mobile" class="fixed inset-0 z-[60] bg-scrim" aria-hidden="true" @click="hide()"></div>
    <div
      v-if="open" ref="panel" role="dialog" aria-label="Pilih tanggal" tabindex="-1"
      :class="['fixed z-[61] overflow-y-auto border border-line-strong bg-surface p-3 outline-none', mobile ? 'inset-x-0 bottom-0 max-h-[85dvh] rounded-t-lg pb-[calc(env(safe-area-inset-bottom)+.75rem)]' : 'rounded-md']"
      :style="pos" @keydown="onKey"
    >
      <template v-if="hasDate">
        <div class="mb-2 flex items-center gap-1">
          <button type="button" class="grid size-9 cursor-pointer place-items-center rounded-sm text-muted hover:bg-surface-2 hover:text-fg" aria-label="Bulan sebelumnya" @click="shift(-1)"><ChevronLeft class="size-5" /></button>
          <span class="flex-1 text-center font-semibold">{{ MONTHS[view.getMonth()] }} {{ view.getFullYear() }}</span>
          <button type="button" class="grid size-9 cursor-pointer place-items-center rounded-sm text-muted hover:bg-surface-2 hover:text-fg" aria-label="Bulan berikutnya" @click="shift(1)"><ChevronRight class="size-5" /></button>
        </div>
        <div class="grid grid-cols-7 text-center text-xs text-muted" aria-hidden="true"><span v-for="w in WEEK" :key="w" class="py-1">{{ w }}</span></div>
        <div class="grid grid-cols-7 gap-0.5" role="grid">
          <button
            v-for="c in cells" :key="c.key" type="button" role="gridcell" :data-day="c.key" :data-focus="c.key === focusDay ? 1 : undefined" :tabindex="c.key === focusDay ? 0 : -1"
            :disabled="c.off" :aria-selected="c.key === day" :aria-current="c.today ? 'date' : undefined"
            :class="[
              'grid size-10 cursor-pointer place-items-center rounded-sm text-sm tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent disabled:cursor-not-allowed disabled:opacity-30',
              c.key === day ? 'bg-accent font-semibold text-accent-ink' : c.out ? 'text-muted hover:bg-surface-2' : 'hover:bg-surface-2',
              c.today && c.key !== day ? 'border border-accent' : '',
            ]"
            @click="pickDay(c)"
          >{{ c.n }}</button>
        </div>
      </template>

      <div v-if="hasTime" :class="[hasDate && 'mt-3 border-t border-line pt-3']">
        <p class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-muted"><Clock class="size-3.5" aria-hidden="true" /> Jam (WIB)</p>
        <div class="grid grid-cols-2 gap-2">
          <div class="grid max-h-36 grid-cols-4 gap-0.5 overflow-y-auto rounded-sm border border-line p-1" role="listbox" aria-label="Jam">
            <button v-for="h in HOURS" :key="h" type="button" role="option" :aria-selected="h === hh" :class="['h-8 cursor-pointer rounded-sm text-sm tabular-nums hover:bg-surface-2', h === hh && '!bg-accent font-semibold text-accent-ink']" @click="pickTime(h, null)">{{ pad(h) }}</button>
          </div>
          <div class="grid max-h-36 grid-cols-3 gap-0.5 overflow-y-auto rounded-sm border border-line p-1" role="listbox" aria-label="Menit">
            <button v-for="m in MINUTES" :key="m" type="button" role="option" :aria-selected="m === mm" :class="['h-8 cursor-pointer rounded-sm text-sm tabular-nums hover:bg-surface-2', m === mm && '!bg-accent font-semibold text-accent-ink']" @click="pickTime(null, m)">{{ pad(m) }}</button>
          </div>
        </div>
      </div>

      <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-2">
        <button type="button" class="min-h-9 cursor-pointer rounded-sm px-2 text-sm font-medium text-accent-text hover:bg-surface-2" @click="today">{{ type === 'time' ? 'Sekarang' : 'Hari ini' }}</button>
        <button v-if="clearable && model" type="button" class="min-h-9 cursor-pointer rounded-sm px-2 text-sm text-muted hover:bg-surface-2 hover:text-fg" @click="clear">Kosongkan</button>
        <button v-if="hasTime" type="button" class="min-h-9 cursor-pointer rounded-sm bg-accent px-4 text-sm font-semibold text-accent-ink" @click="hide()">Selesai</button>
      </div>
    </div>
  </Teleport>
</template>
