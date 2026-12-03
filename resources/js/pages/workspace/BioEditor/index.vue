<script setup>
// U-05 — builder bio link milik satu kartu. Satu kartu boleh punya maks. 3 bio link (mis. Kerja / Pameran / Personal),
// hanya satu yang aktif. Desktop: kiri = susunan blok + pustaka, tengah = preview ponsel yang bisa diklik (pilih blok,
// "+" sisip, seret urutkan), kanan = pengaturan blok terpilih saja (atau pengaturan halaman). Ponsel/tablet: preview
// penuh, pengaturan & pustaka sebagai bottom sheet. Riwayat urungkan per sesi; peringatan sebelum keluar bila belum disimpan.
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CircleCheck, Copy, CopyPlus, ExternalLink, Globe, Layers, Plus, Redo2, Save, Settings2, Trash2, Undo2 } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppModal from '@/components/ui/AppModal/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'
import LeaveConfirm from '@/components/common/LeaveConfirm/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import BioPageSettings from '@/components/bio/BioPageSettings/index.vue'
import BlockActions from '@/components/bio/BlockActions/index.vue'
import BlockInspector from '@/components/bio/BlockInspector/index.vue'
import BlockLibrary from '@/components/bio/BlockLibrary/index.vue'
import BlockList from '@/components/bio/BlockList/index.vue'
import PublicProfileView from '@/components/profile/PublicProfileView/index.vue'
import { bioPagesApi, cardsApi, profilesApi } from '@/api/workspace'
import { useAction } from '@/composables/useAsync'
import { useLeaveGuard } from '@/composables/useLeaveGuard'
import { BLOCK_META, MAX_BLOCKS, MAX_PAGES, SINGLE, blockPayload, editableData, newBlock, presentBlock, scheduleState, templateBlocks } from '@/lib/bioBlocks'
import { BIO_DEFAULTS, resolveTheme, themeChoice } from '@/lib/bioTheme'
import { previewLinks } from '@/lib/contacts'
import { createHistory } from '@/lib/history'
import { useToastStore } from '@/stores/toast'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const auth = useAuthStore()
const token = route.params.token
const { busy, run } = useAction()

const card = ref(null)
const profile = ref(null)
const serverPreview = ref(null)
const catalog = ref(null)
const form = reactive({})
const fields = ref([])
const errors = ref({})
const profileId = ref(null)
const contactCatalog = ref(null)
const plan = ref(null) // BioPlan dari server: blok/formulir/tema yang boleh dipakai

// ── Halaman bio ────────────────────────────────────────────
const pages = ref([])
const pageLimit = ref(MAX_PAGES) // kartu fisik maks. MAX_PAGES, kartu digital 1 (meta.limit)
const saved = ref({}) // id halaman → snapshot terakhir yang tersimpan (deteksi perubahan)
const savedProfile = ref('') // snapshot identitas + kontak
const currentId = ref(null)
const page = computed(() => pages.value.find((p) => p.id === currentId.value) ?? null)

const toLocal = (p) => ({
  id: p.id,
  name: p.name,
  is_active: p.is_active,
  theme: { ...BIO_DEFAULTS, accent: null, ...themeChoice(p.theme) },
  blocks: p.blocks.map((b) => ({ ...b, key: b.id, show_from: b.show_from ?? '', show_until: b.show_until ?? '', data: editableData(b.type, b.data) })),
})
const payload = (p) => ({ name: p.name.trim(), theme: { ...p.theme }, blocks: p.blocks.map(blockPayload) })
const snapshot = (p) => JSON.stringify(payload(p))
const isDirty = (p) => snapshot(p) !== saved.value[p.id]
const dirtyPages = computed(() => pages.value.filter(isDirty))
const profileSnap = () => JSON.stringify([form, fields.value.map(({ id, type, label, value, meta, is_primary, is_visible, in_vcard }) => [id, type, label, value, meta, is_primary, is_visible, in_vcard])])
const profileDirty = computed(() => !!profile.value && profileSnap() !== savedProfile.value)
const dirty = computed(() => dirtyPages.value.length > 0 || profileDirty.value)

function remember(p) {
  saved.value = { ...saved.value, [p.id]: snapshot(p) }
}
/** Data server menggantikan salinan lokal satu halaman (setelah simpan / dibuat). */
function replacePage(serverPage) {
  const local = toLocal(serverPage)
  const i = pages.value.findIndex((p) => p.id === local.id)
  if (i === -1) pages.value = [...pages.value, local]
  else pages.value.splice(i, 1, local)
  remember(local)
  return local
}
/** Daftar dari server (aktifkan / hapus): ambil status aktif & buang yang terhapus, tanpa membuang editan lokal. */
function syncList(list) {
  pages.value = list.map((sp) => {
    const local = pages.value.find((p) => p.id === sp.id)
    if (local) return { ...local, is_active: sp.is_active }
    const fresh = toLocal(sp)
    remember(fresh)
    return fresh
  })
  if (!page.value) currentId.value = pages.value.find((p) => p.is_active)?.id ?? pages.value[0]?.id
}

function apply(p) {
  profile.value = p
  Object.assign(form, {
    display_name: p.display_name, title: p.title || '', company: p.company || '', bio: p.bio || '',
    locale: p.locale, show_exchange_form: p.show_exchange_form, is_indexable: p.is_indexable,
    // Pixel & SEO (Pro+)
    seo_title: p.seo_title || '', seo_description: p.seo_description || '', seo_image: p.seo_image ?? null,
    meta_pixel_id: p.meta_pixel_id || '', ga4_id: p.ga4_id || '',
  })
  fields.value = p.fields.map((f) => ({ ...f, meta: { ...(f.meta || {}) } }))
  savedProfile.value = profileSnap()
}

async function load() {
  const c = (await cardsApi.get(token)).data
  if (!c.profile) throw new Error('no profile')
  card.value = c
  profileId.value = c.profile.id
  const [p, pv, cat, ct, pg] = await Promise.all([
    profilesApi.get(profileId.value), profilesApi.preview(profileId.value), profilesApi.themes(), profilesApi.contactTypes(), bioPagesApi.list(profileId.value),
  ])
  contactCatalog.value = ct.data
  serverPreview.value = pv.data
  catalog.value = cat.data
  apply(p.data)
  pageLimit.value = pg.meta?.limit ?? MAX_PAGES
  plan.value = pg.meta?.plan ?? null
  pages.value = []
  pg.data.forEach(replacePage)
  currentId.value = pages.value.find((x) => x.is_active)?.id ?? pages.value[0]?.id
}
load().catch(() => router.replace(`/cards/${token}`))

// ── Pilihan & tata letak ───────────────────────────────────
const IDENTITY = '__identity'
const selected = ref(null) // kunci blok | IDENTITY | null (= pengaturan halaman)
const insertAt = ref(null) // posisi sisip berikutnya dari tombol "+"
const sheet = ref(null) // ponsel/tablet: 'library' | 'blocks' | 'inspector' | 'page'
const desktop = ref(true)
let mq = null
const onMq = () => (desktop.value = mq.matches)
onMounted(() => {
  mq = window.matchMedia('(min-width: 1280px)') // 3 panel butuh ruang; di bawahnya = mode tablet (sheet)
  onMq()
  mq.addEventListener('change', onMq)
  window.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
  mq?.removeEventListener('change', onMq)
  window.removeEventListener('keydown', onKey)
})

const keyOf = (b) => b.id || b.key
const blocks = computed(() => page.value?.blocks ?? [])
const selIndex = computed(() => blocks.value.findIndex((b) => keyOf(b) === selected.value))
const selBlock = computed(() => blocks.value[selIndex.value] ?? null)
const full = computed(() => blocks.value.length >= MAX_BLOCKS)
const errorIdx = computed(() => [...new Set(Object.keys(errors.value).map((k) => /^blocks\.(\d+)\./.exec(k)?.[1]).filter(Boolean).map(Number))])

function select(key) {
  selected.value = key
  insertAt.value = null
  if (!desktop.value) sheet.value = key === IDENTITY ? 'page' : 'inspector'
  if (key && key !== IDENTITY) nextTick(() => document.querySelector(`[data-block="${CSS.escape(key)}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))
}
function openInsert(i) {
  insertAt.value = i
  if (!desktop.value) sheet.value = 'library'
  else nextTick(() => document.getElementById('bio-library')?.scrollIntoView({ block: 'start', behavior: 'smooth' }))
}
const at = () => insertAt.value ?? (selIndex.value >= 0 ? selIndex.value + 1 : blocks.value.length)
function insert(list, index = at()) {
  if (blocks.value.length + list.length > MAX_BLOCKS) return toast.error(`Maksimal ${MAX_BLOCKS} blok per bio link.`)
  page.value.blocks.splice(index, 0, ...list)
  insertAt.value = null
  select(keyOf(list[0]))
}
function addType(type, index) {
  if (SINGLE.includes(type) && blocks.value.some((b) => b.type === type)) return toast.error(`Blok ${BLOCK_META[type].label} cukup satu per bio link.`)
  insert([newBlock(type)], index)
}
function move({ from, to }) {
  const list = page.value.blocks
  if (to < 0 || to >= list.length || from === to) return
  const [b] = list.splice(from, 1)
  list.splice(to, 0, b)
}
function remove(i) {
  const [b] = page.value.blocks.splice(i, 1)
  if (keyOf(b) === selected.value) selected.value = null
  if (!desktop.value && sheet.value === 'inspector') sheet.value = null
  toast.ok(`Blok ${BLOCK_META[b.type]?.label ?? ''} dihapus. Tekan Urungkan untuk mengembalikan.`)
}
function duplicate(i) {
  const src = page.value.blocks[i]
  const copy = { ...JSON.parse(JSON.stringify(src)), id: null, key: crypto.randomUUID() }
  if (copy.type === 'form') copy.data.fields = copy.data.fields.map((f) => ({ ...f, id: '', key: crypto.randomUUID() }))
  if (Array.isArray(copy.data.items)) copy.data.items = copy.data.items.map((it) => ({ ...it, key: crypto.randomUUID() }))
  insert([copy], i + 1)
}
const toggle = (i) => (page.value.blocks[i].is_visible = !page.value.blocks[i].is_visible)

// ── Urungkan (per halaman, selama sesi) ────────────────────
const histories = new Map()
const state = () => ({ name: page.value.name, theme: page.value.theme, blocks: page.value.blocks })
const history = () => {
  if (!histories.has(page.value.id)) histories.set(page.value.id, createHistory(state(), 80))
  return histories.get(page.value.id)
}
const canUndo = ref(false)
const canRedo = ref(false)
let restoring = false
let timer = null
const sync = () => { const h = history(); canUndo.value = h.canUndo; canRedo.value = h.canRedo }
watch(() => page.value && JSON.stringify(state()), () => {
  if (!page.value) return
  if (restoring) { restoring = false; return }
  clearTimeout(timer)
  timer = setTimeout(() => { history().push(state()); sync() }, 350) // ketikan beruntun = satu langkah
})
watch(currentId, () => page.value && sync())
function restore(s) {
  restoring = JSON.stringify(s) !== JSON.stringify(state())
  Object.assign(page.value, { name: s.name, theme: s.theme, blocks: s.blocks })
  if (selected.value && selected.value !== IDENTITY && !s.blocks.some((b) => keyOf(b) === selected.value)) selected.value = null
  sync()
}
function undo() {
  clearTimeout(timer)
  history().push(state()) // perubahan yang belum terekam ikut dulu
  if (history().canUndo) restore(history().undo())
}
function redo() {
  if (history().canRedo) restore(history().redo())
}
function onKey(e) {
  if (!page.value) return
  if (e.target.closest?.('input, textarea, select, [contenteditable], [role=dialog]')) return // urungkan bawaan di dalam isian teks
  if (e.key === 'Delete' && !e.ctrlKey && !e.metaKey && selIndex.value >= 0) { e.preventDefault(); remove(selIndex.value); return }
  if (!(e.ctrlKey || e.metaKey)) return
  const k = e.key.toLowerCase()
  if (k === 'z' && !e.shiftKey) { e.preventDefault(); undo() }
  else if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); redo() }
  else if (k === 's') { e.preventDefault(); save() }
}

// ── Preview langsung ───────────────────────────────────────
const asNow = ref(false) // pratinjau seperti yang dilihat pengunjung saat ini (jadwal tampil & blok tersembunyi diterapkan)
const clock = ref(Date.now())
let clockTimer = null
onMounted(() => { clockTimer = setInterval(() => (clock.value = Date.now()), 30_000) })
onBeforeUnmount(() => clearInterval(clockTimer))
const visible = computed(() => fields.value.filter((f) => f.is_visible && String(f.value ?? '').trim()))
const typesByKey = computed(() => Object.fromEntries((contactCatalog.value?.types ?? []).map((t) => [t.key, t])))
const live = computed(() => {
  if (!serverPreview.value || !catalog.value || !page.value) return null
  const first = (type) => visible.value.find((f) => f.type === type && f.is_primary) ?? visible.value.find((f) => f.type === type)
  // field yang tampil sebagai tombol cepat tidak diulang di daftar tautan (sama dengan server)
  const quickIdx = new Set(['whatsapp', 'phone', 'email'].map(first).filter(Boolean).map((f) => fields.value.indexOf(f)))
  return {
    ...serverPreview.value,
    display_name: form.display_name || '—',
    title: form.title, company: form.company, bio: form.bio,
    avatar_url: profile.value.avatar_url,
    theme: resolveTheme(catalog.value, page.value.theme),
    quick: Object.fromEntries(['whatsapp', 'phone', 'email'].filter(first).map((k) => [k, '#'])),
    links: previewLinks(fields.value, typesByKey.value, quickIdx),
    // builder: semua blok tampil (yang belum lengkap = placeholder, yang disembunyikan = redup)
    // "Lihat seperti sekarang": blok di luar jadwal tampil disembunyikan seperti di halaman publik
    blocks: page.value.blocks.filter((b) => !asNow.value || (b.is_visible && scheduleState(b, clock.value) !== 'upcoming' && scheduleState(b, clock.value) !== 'ended'))
      .map((b) => ({ ...(presentBlock(b) ?? { type: b.type, placeholder: true }), id: keyOf(b), hidden: !b.is_visible, scheduled: scheduleState(b, clock.value) })),
    exchange: form.show_exchange_form ? { url: null, t: null } : null,
  }
})

// ── Simpan ─────────────────────────────────────────────────
/** Simpan identitas, kontak, lalu setiap bio yang berubah. Bio yang gagal divalidasi langsung dibuka & bloknya dipilih. */
async function save() {
  errors.value = {}
  let failing = null
  try {
    await run(async () => {
      if (profileDirty.value) {
        await profilesApi.update(profileId.value, {
          display_name: form.display_name, title: form.title || null, company: form.company || null, bio: form.bio || null,
          locale: form.locale, show_exchange_form: form.show_exchange_form, is_indexable: form.is_indexable,
          seo_title: form.seo_title.trim() || null, seo_description: form.seo_description.trim() || null, seo_image: form.seo_image?.path ?? null,
          meta_pixel_id: form.meta_pixel_id.trim() || null, ga4_id: form.ga4_id.trim().toUpperCase() || null,
        })
        const res = await profilesApi.saveFields(profileId.value, fields.value
          .filter((f) => String(f.value ?? '').trim() !== '' || f.id)
          .map(({ id: fid, type, label, value, meta, is_primary, is_visible, in_vcard }) => ({ id: fid, type, label, value, meta, is_primary, is_visible, in_vcard })))
        apply(res.data)
      }
      for (const p of dirtyPages.value) {
        failing = p.id
        const before = p.blocks.map((b) => ({ key: keyOf(b), fields: b.type === 'form' ? b.data.fields.map((f) => f.id || f.key) : null }))
        const fresh = replacePage((await bioPagesApi.save(profileId.value, p.id, payload(p))).data)
        // blok/pertanyaan baru mendapat ID server → pilihan tetap pada blok yang sama, dan riwayat urungkan ikut memakai
        // ID itu (mengurungkan tidak membuat ulang formulir dengan ID baru yang memutus jawaban lama)
        const i = before.findIndex((x) => x.key === selected.value)
        if (i >= 0 && fresh.blocks[i]) selected.value = keyOf(fresh.blocks[i])
        const idOf = new Map()
        const fieldIdOf = new Map()
        before.forEach((x, k) => {
          const nb = fresh.blocks[k]
          if (!nb) return
          idOf.set(x.key, nb.id)
          x.fields?.forEach((fk, j) => nb.data.fields?.[j] && fieldIdOf.set(fk, nb.data.fields[j].id))
        })
        const h = histories.get(p.id)
        if (h) {
          h.map((st) => ({ ...st, blocks: st.blocks.map((b) => {
            const id = b.id || idOf.get(b.key)
            const data = b.type === 'form' ? { ...b.data, fields: b.data.fields.map((f) => (f.id ? f : { ...f, id: fieldIdOf.get(f.key) ?? '' })) } : b.data
            return { ...b, id: id ?? null, key: id ?? b.key, data }
          }) }))
          h.replace({ name: fresh.name, theme: fresh.theme, blocks: fresh.blocks }) // langkah yang sama, hanya ID/kunci baru
        }
      }
      failing = null
      if (page.value) sync()
    }, 'Bio link disimpan. Kartu langsung menampilkan perubahan.')
    return true
  } catch (e) {
    errors.value = e.fields || {}
    if (failing) currentId.value = failing
    await nextTick()
    const bad = errorIdx.value[0]
    if (bad !== undefined && blocks.value[bad]) select(keyOf(blocks.value[bad]))
    else if (Object.keys(errors.value).some((k) => !k.startsWith('blocks.'))) select(IDENTITY)
    return false
  }
}

// ── Kelola bio (buat, salin, aktifkan, hapus) ──────────────
const creating = ref(null) // { name, from: 'blank' | id halaman sumber }
const deleting = ref(null)
const working = ref(false)

function openCreate(from = 'blank') {
  const src = pages.value.find((p) => p.id === from)
  creating.value = { name: src ? `${src.name} (salinan)`.slice(0, 40) : '', from }
}
async function create() {
  const name = creating.value.name.trim()
  if (!name) return toast.error('Beri nama bio link ini, mis. "Pameran" atau "Personal".')
  if (dirty.value && !(await save())) return // salinan memakai versi tersimpan
  working.value = true
  try {
    const res = await bioPagesApi.create(profileId.value, { name, from: creating.value.from === 'blank' ? null : creating.value.from })
    currentId.value = replacePage(res.data).id
    selected.value = null
    creating.value = null
    toast.ok('Bio link baru dibuat. Isi lalu tekan Simpan; aktifkan bila ingin tampil saat kartu di-tap.')
  } catch (e) {
    toast.error(e.fields?.name?.[0] ?? e.message)
  } finally {
    working.value = false
  }
}
async function activate() {
  if (isDirty(page.value) && !(await save())) return
  working.value = true
  try {
    syncList((await bioPagesApi.activate(profileId.value, page.value.id)).data)
    toast.ok(`"${page.value.name}" sekarang tampil saat kartu di-tap.`)
  } catch (e) {
    toast.error(e.message)
  } finally {
    working.value = false
  }
}
async function removePage() {
  working.value = true
  try {
    const id = deleting.value.id
    syncList((await bioPagesApi.remove(profileId.value, id)).data)
    const { [id]: _, ...rest } = saved.value
    saved.value = rest
    histories.delete(id)
    deleting.value = null
    toast.ok('Bio link dihapus.')
  } catch (e) {
    toast.error(e.message)
  } finally {
    working.value = false
  }
}
function switchPage(id) {
  currentId.value = id
  selected.value = null
  insertAt.value = null
}

const guard = useLeaveGuard(() => dirty.value)
async function saveAndLeave() {
  if (await save()) guard.leave()
  else guard.stay() // tampilkan kesalahan validasi di editor
}

async function upload(e) {
  const file = e.target.files?.[0]
  e.target.value = ''
  if (!file) return
  const res = await run(() => profilesApi.uploadAvatar(profileId.value, file), 'Foto diperbarui').catch(() => null)
  if (res) profile.value.avatar_url = res.data.avatar_url
}
async function copyUrl() {
  try { await navigator.clipboard.writeText(card.value.url); toast.ok('Tautan disalin') } catch { toast.push(card.value.url) }
}
const libraryTitle = computed(() => (insertAt.value !== null ? `Sisipkan di posisi ${insertAt.value + 1}` : 'Tambah blok'))
</script>

<template>
  <div v-if="!live" class="grid gap-4" aria-busy="true"><AppSkeleton class="!h-8 w-2/5" /><AppSkeleton class="!h-96" /></div>
  <div v-else class="grid min-w-0 gap-4">
    <PageHeader eyebrow="Bio link" :title="card.label || `Kartu ${card.short_code}`" :back="`/cards/${token}`" back-label="Kartu">
      <template #meta>
        <div class="flex min-w-0 flex-wrap items-center gap-2 text-sm">
          <span class="min-w-0 truncate font-mono text-muted">{{ card.url }}</span>
          <button type="button" class="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-md px-2 font-semibold text-accent-text hover:bg-surface-2" @click="copyUrl"><Copy class="size-4" /> Salin</button>
        </div>
      </template>
      <AppBadge v-if="dirty" tone="warn" dot>Belum disimpan</AppBadge>
      <AppBadge v-else tone="ok" dot>Tersimpan</AppBadge>
      <AppButton variant="ghost" icon :disabled="!canUndo" aria-label="Urungkan (Ctrl+Z)" title="Urungkan (Ctrl+Z)" @click="undo"><Undo2 class="size-5" /></AppButton>
      <AppButton variant="ghost" icon :disabled="!canRedo" aria-label="Ulangi (Ctrl+Shift+Z)" title="Ulangi (Ctrl+Shift+Z)" @click="redo"><Redo2 class="size-5" /></AppButton>
      <AppButton v-if="auth.workspace?.type === 'personal'" variant="ghost" to="/domain" title="Domain sendiri (Pro+)"><Globe class="size-5" /> Domain</AppButton>
      <AppButton variant="secondary" :href="card.url" target="_blank" rel="noopener"><ExternalLink class="size-5" /> Buka</AppButton>
      <AppButton :loading="busy" @click="save">Simpan</AppButton>
    </PageHeader>

    <!-- Pilihan bio link kartu ini (fisik maks. 3, digital 1; satu aktif) -->
    <section class="flex min-w-0 flex-wrap items-center gap-2 rounded-md border border-line bg-surface p-2" aria-label="Bio link kartu ini">
      <div class="flex min-w-0 flex-wrap items-center gap-2" role="tablist" aria-label="Pilih bio link">
        <button
          v-for="p in pages"
          :key="p.id"
          type="button"
          role="tab"
          :aria-selected="p.id === currentId"
          class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-md border border-line px-3 text-sm font-semibold aria-selected:border-accent aria-selected:bg-surface-2"
          @click="switchPage(p.id)"
        >
          <span class="max-w-32 truncate">{{ p.name || 'Tanpa nama' }}</span>
          <AppBadge v-if="p.is_active" tone="ok" dot>Aktif</AppBadge>
          <span v-if="isDirty(p)" class="size-2 rounded-full bg-warn" title="Belum disimpan" aria-label="Belum disimpan"></span>
        </button>
        <AppButton v-if="pages.length < pageLimit" variant="ghost" :disabled="working" @click="openCreate()"><Plus class="size-5" /> Bio baru</AppButton>
      </div>
      <div class="flex flex-wrap items-center gap-1 sm:ml-auto">
        <span v-if="page.is_active" class="flex min-h-10 items-center gap-1.5 px-2 text-sm text-ok"><CircleCheck class="size-4" /> Tampil saat di-tap</span>
        <AppButton v-else variant="secondary" :loading="working" @click="activate"><CircleCheck class="size-5" /> Jadikan aktif</AppButton>
        <AppButton v-if="pages.length < pageLimit" variant="ghost" icon :disabled="working" aria-label="Duplikat bio link ini" title="Duplikat" @click="openCreate(page.id)"><CopyPlus class="size-5" /></AppButton>
        <AppButton v-if="!page.is_active" variant="ghost" icon :disabled="working" aria-label="Hapus bio link ini" title="Hapus" @click="deleting = page"><Trash2 class="size-5 text-danger" /></AppButton>
        <span class="px-2 text-sm text-muted">{{ pages.length }}/{{ pageLimit }}</span>
      </div>
    </section>

    <!-- ponsel/tablet: bilah aksi menempel di atas area scroll (tidak bertabrakan dengan navigasi bawah) -->
    <nav v-if="!desktop" class="sticky -top-6 z-20 -mx-4 grid grid-cols-5 gap-1 border-b border-line bg-bg px-2 py-1.5 md:-mx-6 lg:-top-8 lg:-mx-8" aria-label="Aksi builder">
      <button type="button" class="grid min-h-12 cursor-pointer justify-items-center gap-0.5 rounded-md text-xs font-semibold hover:bg-surface-2" @click="openInsert(null)"><Plus class="size-5" /> Tambah</button>
      <button type="button" class="grid min-h-12 cursor-pointer justify-items-center gap-0.5 rounded-md text-xs font-semibold hover:bg-surface-2" @click="sheet = 'blocks'"><Layers class="size-5" /> Susunan</button>
      <button type="button" class="grid min-h-12 cursor-pointer justify-items-center gap-0.5 rounded-md text-xs font-semibold hover:bg-surface-2" @click="select(IDENTITY)"><Settings2 class="size-5" /> Halaman</button>
      <button type="button" class="grid min-h-12 cursor-pointer justify-items-center gap-0.5 rounded-md text-xs font-semibold hover:bg-surface-2 disabled:opacity-40" :disabled="!canUndo" @click="undo"><Undo2 class="size-5" /> Urungkan</button>
      <button type="button" class="relative grid min-h-12 cursor-pointer justify-items-center gap-0.5 rounded-md bg-accent text-xs font-semibold text-accent-ink disabled:opacity-60" :disabled="busy" @click="save">
        <Save class="size-5" /> Simpan<span v-if="dirty" class="absolute top-1.5 right-2 size-2 rounded-full bg-warn" aria-label="Belum disimpan"></span>
      </button>
    </nav>

    <div class="grid min-w-0 items-start gap-4 xl:grid-cols-[270px_minmax(0,1fr)_320px] 2xl:grid-cols-[300px_minmax(0,1fr)_400px]">
      <!-- kiri (desktop): susunan + pustaka -->
      <aside v-if="desktop" class="sticky top-4 grid max-h-[calc(100dvh-2rem)] min-w-0 content-start gap-5 overflow-y-auto overscroll-contain pr-1" aria-label="Susunan & pustaka blok">
        <div class="grid gap-2">
          <div class="flex items-center justify-between"><span class="label">Susunan · {{ blocks.length }}/{{ MAX_BLOCKS }}</span>
            <button type="button" :aria-pressed="selected === null || selected === IDENTITY" class="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-md px-2 text-sm font-semibold text-accent-text hover:bg-surface-2" @click="select(IDENTITY)"><Settings2 class="size-4" /> Halaman</button>
          </div>
          <BlockList :blocks="blocks" :selected="selected" :errors="errorIdx" :full="full" @select="select" @toggle="toggle" @remove="remove" @move="move" @duplicate="duplicate" />
        </div>
        <div id="bio-library" class="grid gap-2 border-t border-line pt-4">
          <div class="flex items-center justify-between gap-2">
            <span class="font-semibold">{{ libraryTitle }}</span>
            <button v-if="insertAt !== null" type="button" class="cursor-pointer text-sm text-muted underline" @click="insertAt = null">Batal sisip</button>
          </div>
          <BlockLibrary dense :blocks="blocks" :plan="plan" :full="full" :singles="SINGLE" @add="(t) => addType(t)" @template="(tpl) => insert(templateBlocks(tpl))" />
        </div>
      </aside>

      <!-- tengah: preview yang bisa diklik -->
      <section class="grid min-w-0 gap-2 xl:sticky xl:top-4" aria-label="Preview bio link">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="label hidden xl:block">Preview · klik blok untuk mengatur<template v-if="!page.is_active"> · belum aktif</template></span>
          <AppToggle v-model="asNow" class="text-sm">Lihat seperti sekarang</AppToggle>
        </div>
        <div class="mx-auto w-full max-w-[420px] rounded-[28px] border border-line-strong bg-surface p-2">
          <div class="overflow-y-auto overscroll-contain rounded-[20px] scrollbar-none xl:h-[calc(100dvh-9rem)] xl:max-h-[780px]" tabindex="0" aria-label="Preview bio link (bisa di-scroll)">
            <PublicProfileView :profile="live" preview :editable="!asNow" :selected="selected" @select="select" @insert="openInsert" @move="move" @drop-type="({ type, index }) => addType(type, index)" />
          </div>
        </div>
      </section>

      <!-- kanan (desktop): pengaturan blok terpilih / halaman -->
      <aside v-if="desktop" class="sticky top-4 max-h-[calc(100dvh-2rem)] min-w-0 overflow-y-auto overscroll-contain rounded-md border border-line bg-surface p-4" aria-label="Pengaturan">
        <div v-if="selBlock">
          <BlockActions :block="selBlock" :index="selIndex" :count="blocks.length" :can-duplicate="!full && !SINGLE.includes(selBlock.type)" @move="(to) => move({ from: selIndex, to })" @toggle="toggle(selIndex)" @duplicate="duplicate(selIndex)" @remove="remove(selIndex)" />
          <BlockInspector :key="keyOf(selBlock)" :block="selBlock" :index="selIndex" :errors="errors" :profile-id="profileId" />
        </div>
        <template v-else>
          <div class="mb-4 grid gap-1">
            <span class="font-semibold">Pengaturan halaman</span>
            <span class="text-sm text-muted">Klik blok di preview atau di susunan untuk mengatur isinya.</span>
          </div>
          <BioPageSettings v-model:fields="fields" :form="form" :page="page" :profile="profile" :catalog="catalog" :contact-catalog="contactCatalog" :profile-id="profileId" :errors="errors" :plan="plan" @upload="upload" />
        </template>
      </aside>
    </div>

    <template v-if="!desktop">
      <AppModal v-if="sheet === 'library'" sheet :title="libraryTitle" @close="sheet = null; insertAt = null">
        <BlockLibrary :blocks="blocks" :plan="plan" :full="full" :singles="SINGLE" @add="(t) => addType(t)" @template="(tpl) => insert(templateBlocks(tpl))" />
      </AppModal>
      <AppModal v-else-if="sheet === 'blocks'" sheet :title="`Susunan blok · ${blocks.length}/${MAX_BLOCKS}`" @close="sheet = null">
        <BlockList :blocks="blocks" :selected="selected" :errors="errorIdx" :full="full" @select="select" @toggle="toggle" @remove="remove" @move="move" @duplicate="duplicate" />
      </AppModal>
      <AppModal v-else-if="sheet === 'inspector' && selBlock" sheet :label="BLOCK_META[selBlock.type]?.label" @close="sheet = null">
        <BlockActions :block="selBlock" :index="selIndex" :count="blocks.length" :can-duplicate="!full && !SINGLE.includes(selBlock.type)" @move="(to) => move({ from: selIndex, to })" @toggle="toggle(selIndex)" @duplicate="duplicate(selIndex)" @remove="remove(selIndex)" />
        <BlockInspector :key="keyOf(selBlock)" :block="selBlock" :index="selIndex" :errors="errors" :profile-id="profileId" />
        <template #footer>
          <AppButton variant="secondary" @click="sheet = null">Selesai</AppButton>
          <AppButton :loading="busy" @click="save">Simpan</AppButton>
        </template>
      </AppModal>
      <AppModal v-else-if="sheet === 'page'" sheet title="Pengaturan halaman" @close="sheet = null; selected = null">
        <BioPageSettings v-model:fields="fields" :form="form" :page="page" :profile="profile" :catalog="catalog" :contact-catalog="contactCatalog" :profile-id="profileId" :errors="errors" :plan="plan" @upload="upload" />
        <template #footer>
          <AppButton variant="secondary" @click="sheet = null; selected = null">Selesai</AppButton>
          <AppButton :loading="busy" @click="save">Simpan</AppButton>
        </template>
      </AppModal>
    </template>

    <AppModal v-if="creating" size="sm" :title="creating.from !== 'blank' ? 'Duplikat bio link' : 'Bio link baru'" description="Satu kartu bisa punya 3 bio link; hanya satu yang aktif saat kartu di-tap." @close="creating = null">
      <form id="bio-create" class="grid gap-4" @submit.prevent="create">
        <AppField label="Nama"><AppInput v-model="creating.name" maxlength="40" autofocus placeholder="mis. Pameran, Personal" /></AppField>
        <AppField label="Mulai dari">
          <AppSelect v-model="creating.from" :options="[{ value: 'blank', label: 'Halaman kosong (hanya kontak)' }, ...pages.map((p) => ({ value: p.id, label: `Salin dari ${p.name}` }))]" />
        </AppField>
        <p v-if="dirty" class="text-sm text-muted">Perubahan yang belum disimpan akan disimpan dulu.</p>
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="creating = null">Batal</AppButton>
        <AppButton type="submit" form="bio-create" :loading="working || busy">Buat</AppButton>
      </template>
    </AppModal>

    <AppModal v-if="deleting" size="sm" :title="`Hapus bio “${deleting.name}”?`" description="Semua blok di bio link ini ikut terhapus. Identitas dan kontak tidak terpengaruh." @close="deleting = null">
      <template #footer>
        <AppButton variant="secondary" @click="deleting = null">Batal</AppButton>
        <AppButton variant="danger" :loading="working" @click="removePage">Hapus</AppButton>
      </template>
    </AppModal>

    <LeaveConfirm v-if="guard.pending.value" what="perubahan bio link" can-save :saving="busy" @stay="guard.stay" @leave="guard.leave" @save="saveAndLeave" />
  </div>
</template>
