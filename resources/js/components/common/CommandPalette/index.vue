<script setup>
// Pencarian global (Ctrl/⌘ + K): lompat ke halaman mana pun, atau cari kontak, event, dan kartu dari satu kotak.
// Kontak & event dicari ke server (ditunda 250 ms, hanya respons terbaru yang dipakai); kartu dimuat sekali per sesi.
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { CalendarDays, CornerDownLeft, CreditCard, Search, User } from 'lucide-vue-next'
import { cardsApi, eventsApi, leadsApi } from '@/api/workspace'

const props = defineProps({ pages: { type: Array, default: () => [] }, canLeads: Boolean })
const open = defineModel('open', { type: Boolean, default: false })
const router = useRouter()

const q = ref('')
const active = ref(0)
const input = ref(null)
const remote = ref({ leads: [], events: [] })
const busy = ref(false)
let cards = null // dimuat sekali
let seq = 0
let timer

const norm = (s) => String(s ?? '').toLowerCase()
const match = (text) => !q.value.trim() || norm(text).includes(norm(q.value.trim()))

const sections = computed(() => {
  const term = q.value.trim()
  const out = [{ title: 'Halaman', icon: null, rows: props.pages.filter((p) => match(p.label)).slice(0, term ? 6 : 8).map((p) => ({ key: `p:${p.to}`, label: p.label, hint: p.group, icon: p.icon, to: p.to })) }]
  if (term.length >= 2) {
    out.push({ title: 'Kontak', icon: User, rows: remote.value.leads.map((l) => ({ key: `l:${l.id}`, label: l.name, hint: [l.company, l.email].filter(Boolean).join(' · '), icon: User, to: `/connections/${l.id}` })) })
    out.push({ title: 'Event', icon: CalendarDays, rows: remote.value.events.map((e) => ({ key: `e:${e.id}`, label: e.name, hint: e.location, icon: CalendarDays, to: `/events/${e.id}` })) })
    out.push({ title: 'Kartu', icon: CreditCard, rows: (cards ?? []).filter((c) => match(`${c.label} ${c.short_code}`)).slice(0, 4).map((c) => ({ key: `c:${c.token}`, label: c.label || `Kartu ${c.short_code}`, hint: c.short_code, icon: CreditCard, to: `/cards/${c.token}` })) })
  }
  return out.filter((s) => s.rows.length)
})
const flat = computed(() => sections.value.flatMap((s) => s.rows))

async function fetchRemote() {
  const mine = ++seq
  const term = q.value.trim()
  if (term.length < 2) { busy.value = false; remote.value = { leads: [], events: [] }; return }
  busy.value = true
  try {
    const [l, e] = await Promise.all([
      props.canLeads ? leadsApi.list({ q: term, per_page: 5 }).catch(() => ({ data: [] })) : { data: [] },
      eventsApi.list({ q: term, per_page: 4 }).catch(() => ({ data: [] })),
    ])
    if (mine === seq) remote.value = { leads: l.data ?? [], events: e.data ?? [] }
  } finally {
    if (mine === seq) busy.value = false
  }
}
watch(q, () => {
  active.value = 0
  clearTimeout(timer)
  timer = setTimeout(fetchRemote, 250)
})
watch(flat, (rows) => { if (active.value >= rows.length) active.value = Math.max(0, rows.length - 1) })

watch(open, async (v) => {
  if (!v) return
  q.value = ''
  remote.value = { leads: [], events: [] }
  active.value = 0
  await nextTick()
  input.value?.focus()
  if (cards === null) cards = (await cardsApi.list().catch(() => ({ data: [] }))).data ?? []
})
onBeforeUnmount(() => clearTimeout(timer))

function go(row) {
  if (!row) return
  open.value = false
  router.push(row.to)
}
function onKey(e) {
  if (e.key === 'Escape') { e.preventDefault(); open.value = false }
  else if (e.key === 'ArrowDown') { e.preventDefault(); active.value = (active.value + 1) % Math.max(1, flat.value.length) }
  else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = (active.value - 1 + flat.value.length) % Math.max(1, flat.value.length) }
  else if (e.key === 'Enter') { e.preventDefault(); go(flat.value[active.value]) }
  nextTick(() => document.querySelector('[data-cmd-active="true"]')?.scrollIntoView({ block: 'nearest' }))
}
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[70] grid items-start justify-items-center bg-scrim px-4 pt-[12vh]" @mousedown.self="open = false">
      <div class="w-full max-w-xl overflow-hidden rounded-lg border border-line-strong bg-surface" role="dialog" aria-modal="true" aria-label="Pencarian cepat" @keydown="onKey">
        <div class="flex items-center gap-3 border-b border-line px-4">
          <Search class="size-5 flex-none text-muted" aria-hidden="true" />
          <input
            ref="input" v-model="q" type="text" role="combobox" aria-expanded="true" aria-controls="cmd-list" autocomplete="off" spellcheck="false"
            placeholder="Cari halaman, kontak, event, kartu…" class="h-14 min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-muted"
          />
          <kbd class="hidden rounded-sm border border-line px-1.5 py-0.5 font-mono text-xs text-muted sm:block">Esc</kbd>
        </div>
        <div id="cmd-list" role="listbox" class="max-h-[55vh] overflow-y-auto p-2">
          <template v-for="s in sections" :key="s.title">
            <p class="px-3 pt-2 pb-1 text-xs font-medium text-muted">{{ s.title }}</p>
            <button
              v-for="r in s.rows" :key="r.key" type="button" role="option" :aria-selected="flat[active]?.key === r.key" :data-cmd-active="flat[active]?.key === r.key"
              :class="['flex w-full cursor-pointer items-center gap-3 rounded-md px-3 py-2 text-left', flat[active]?.key === r.key ? 'bg-surface-2' : 'hover:bg-surface-2']"
              @mousemove="active = flat.findIndex((x) => x.key === r.key)" @click="go(r)"
            >
              <component :is="r.icon" v-if="r.icon" class="size-4 flex-none text-muted" aria-hidden="true" />
              <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ r.label }}</span><span v-if="r.hint" class="block truncate text-xs text-muted">{{ r.hint }}</span></span>
              <CornerDownLeft v-if="flat[active]?.key === r.key" class="size-4 flex-none text-muted" aria-hidden="true" />
            </button>
          </template>
          <p v-if="!flat.length && !busy" class="px-3 py-6 text-center text-sm text-muted">Tidak ada yang cocok.</p>
          <p v-if="busy" class="px-3 py-2 text-center text-xs text-muted" aria-live="polite">Mencari…</p>
        </div>
        <p class="hidden border-t border-line px-4 py-2 text-xs text-muted sm:block">↑↓ pilih · Enter buka · Esc tutup</p>
      </div>
    </div>
  </Teleport>
</template>
