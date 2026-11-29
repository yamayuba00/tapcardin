<script setup>
// P-01 / DBD §9 — bio link per kartu: foto + nama + jabatan → tombol cepat → bio → blok (Simpan ke Kontak HP, tombol,
// teks, video, pemisah, kontak & tautan; urutan bebas) → Tukar Kontak.
// Tema (preset, aksen, tata letak header, bentuk foto, sudut, gaya tombol & tautan, font) dari App\Support\Bio\BioTheme;
// warna masuk sebagai variabel CSS semantik di subtree ini, jadi tetap memakai token DBD (tanpa hex).
import { computed, h, onMounted, ref, watch } from 'vue'
import { Clock, EyeOff, Mail, MessageCircle, Phone, Plus, UserPlus, Users } from 'lucide-vue-next'
import BlockIcon from '@/components/bio/BlockIcon/index.vue'
import { BLOCK_META } from '@/lib/bioBlocks'
import BioBlock from '@/components/profile/BioBlock/index.vue'
import ContactLink from '@/components/profile/ContactLink/index.vue'
import ExchangeSheet from '@/components/profile/ExchangeSheet/index.vue'
import SaveContactButton from '@/components/profile/SaveContactButton/index.vue'
import { config } from '@/config'
import { AVATAR_CLASS, BIO_DEFAULTS, CORNER_CLASS, FONT_CLASS, themeStyle } from '@/lib/bioTheme'
import { initials } from '@/lib/format'

// `editable` (builder bio): klik blok = pilih, tombol "+" di antara blok, seret untuk mengurutkan / menaruh blok dari pustaka.
// Blok di `profile.blocks` boleh berisi { placeholder: true } (belum lengkap) dan { hidden: true } (disembunyikan).
const props = defineProps({
  profile: { type: Object, required: true },
  preview: Boolean,
  editable: Boolean,
  selected: { type: String, default: null },
})
const emit = defineEmits(['select', 'insert', 'move', 'drop-type'])
const SCHEDULE_TITLE = { upcoming: 'Terjadwal · belum tampil', live: 'Terjadwal · sedang tampil', ended: 'Terjadwal · sudah berakhir' }

// ── mode builder ──
const BLOCK_MIME = 'application/x-tapcard-block'
const dragFrom = ref(null)
const dropAt = ref(null) // indeks sisip saat menyeret
function onDragOver(e, i) {
  const fromLibrary = [...(e.dataTransfer?.types ?? [])].includes(BLOCK_MIME)
  if (dragFrom.value === null && !fromLibrary) return
  e.preventDefault()
  const r = e.currentTarget.getBoundingClientRect()
  dropAt.value = e.clientY < r.top + r.height / 2 ? i : i + 1
}
function onDrop(e) {
  e.preventDefault()
  const at = dropAt.value ?? blocks.value.length
  const type = e.dataTransfer?.getData(BLOCK_MIME)
  if (type) emit('drop-type', { type, index: at })
  else if (dragFrom.value !== null) {
    const to = at > dragFrom.value ? at - 1 : at
    if (to !== dragFrom.value) emit('move', { from: dragFrom.value, to })
  }
  dragFrom.value = null
  dropAt.value = null
}
const onDragEnd = () => { dragFrom.value = null; dropAt.value = null }
/** Pembungkus blok: di builder menjadi area klik/seret; di halaman publik tidak menambah elemen. */
const Wrap = (p, { slots }) => (p.on ? h('div', p.attrs, slots.default?.()) : slots.default?.())
Wrap.props = ['on', 'attrs']
const wrapAttrs = (b, i) => ({
  class: ['relative -mx-2 cursor-pointer rounded-md px-2 py-1 outline-offset-2',
    props.selected === b.id ? 'outline-2 outline-accent' : 'outline-1 outline-transparent hover:outline-line-strong',
    b.hidden ? 'opacity-45' : '',
    dropAt.value === i ? 'before:absolute before:inset-x-0 before:-top-3.5 before:h-1 before:rounded-full before:bg-accent' : '',
    dropAt.value === i + 1 && i === blocks.value.length - 1 ? 'after:absolute after:inset-x-0 after:-bottom-3.5 after:h-1 after:rounded-full after:bg-accent' : ''],
  draggable: 'true',
  'data-block': b.id,
  role: 'button',
  tabindex: '0',
  'aria-pressed': props.selected === b.id ? 'true' : 'false',
  'aria-label': `Pilih blok ${BLOCK_META[b.type]?.label ?? b.type}${b.hidden ? ' (disembunyikan)' : ''}`,
  // klik di dalam blok (tombol, tautan, formulir) = memilih blok, bukan menjalankannya
  onClickCapture: (e) => { if (!e.target.closest('[data-insert]')) { e.preventDefault(); e.stopPropagation(); emit('select', b.id) } },
  onKeydown: (e) => { if (e.target === e.currentTarget && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); emit('select', b.id) } },
  onDragstart: (e) => { dragFrom.value = i; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(i)) },
  onDragover: (e) => onDragOver(e, i),
  onDrop,
  onDragend: onDragEnd,
})
const insertCls = 'absolute left-1/2 z-10 grid size-7 -translate-x-1/2 cursor-pointer place-items-center rounded-full border border-line-strong bg-surface text-fg hover:border-accent hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-accent'
const identity = computed(() => (props.editable ? {
  class: ['cursor-pointer outline-offset-[-2px]', props.selected === '__identity' ? 'outline-2 outline-accent' : 'hover:outline-1 hover:outline-line-strong'],
  role: 'button', tabindex: '0', 'aria-label': 'Ubah identitas & tampilan',
  onClick: () => emit('select', '__identity'),
  onKeydown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); emit('select', '__identity') } },
} : {}))
const exchanging = ref(false)

const t = computed(() => ({ ...BIO_DEFAULTS, ...props.profile.theme }))
const style = computed(() => themeStyle(props.profile.theme))
// variabel tema diterapkan lewat CSSOM setelah tampil: atribut style di HTML SSR diblokir CSP
const root = ref(null)
const applyTheme = () => Object.entries(style.value).forEach(([k, v]) => root.value?.style.setProperty(k, v))
onMounted(applyTheme)
watch(style, applyTheme)
const corner = computed(() => CORNER_CLASS[t.value.corners])
const role = computed(() => [props.profile.title, props.profile.company].filter(Boolean).join(' · '))
const qris = ref(null) // gambar QRIS yang dibuka layar penuh
const quick = computed(() => [
  props.profile.quick.whatsapp && { key: 'wa', href: props.profile.quick.whatsapp, icon: MessageCircle, label: 'WhatsApp' },
  props.profile.quick.phone && { key: 'tel', href: props.profile.quick.phone, icon: Phone, label: 'Telepon' },
  props.profile.quick.email && { key: 'mail', href: props.profile.quick.email, icon: Mail, label: 'Email' },
].filter(Boolean))
const blocks = computed(() => props.profile.blocks ?? [{ id: 'contacts', type: 'contacts' }]) // tanpa halaman bio: hanya kontak
const rings = [[30, 0.5], [60, 0.32], [90, 0.2], [120, 0.1]]

const primaryBtn = computed(() => [
  'flex min-h-14 w-full items-center justify-center gap-2 px-6 text-base font-semibold no-underline transition-opacity',
  corner.value,
  t.value.button === 'solid' ? 'bg-accent text-accent-ink hover:opacity-90' : 'border-2 border-accent text-accent-text hover:bg-surface-2',
  props.preview ? 'pointer-events-none' : '',
])
const secondaryBtn = computed(() => ['flex min-h-14 w-full items-center justify-center gap-2 border border-line-strong bg-surface px-6 font-semibold text-fg hover:bg-surface-2', corner.value])
const avatarCls = computed(() => [AVATAR_CLASS[t.value.avatar], t.value.header === 'left' ? 'size-20' : 'size-24'])
const nameCls = computed(() => [
  FONT_CLASS[t.value.font], 'relative leading-none font-bold tracking-[-.015em] [overflow-wrap:anywhere]',
  t.value.header === 'left' ? 'text-[32px]' : 'text-[40px]',
])
</script>

<template>
  <div ref="root" class="min-h-full bg-bg text-fg" :data-theme="t.mode">
    <main class="mx-auto flex min-h-full w-full max-w-[480px] flex-col">
      <!-- Header: cover = pita aksen + foto menumpang; left = foto di kiri; center = klasik -->
      <header v-if="t.header === 'cover'" class="relative grid justify-items-center text-center" v-bind="identity">
        <div class="h-32 w-full bg-accent" aria-hidden="true"></div>
        <img v-if="profile.brand?.logo_url" :src="profile.brand.logo_url" :alt="profile.brand.name" class="absolute top-4 left-4 h-8 w-auto" />
        <img v-if="profile.avatar_url" :src="profile.avatar_url" alt="" :class="['-mt-12 border-4 border-bg object-cover', avatarCls]" />
        <div v-else :class="['-mt-12 grid place-items-center border-4 border-bg bg-surface-2 font-display text-[34px] font-bold text-accent-text', avatarCls]" aria-hidden="true">
          {{ initials(profile.display_name) }}
        </div>
        <div class="grid gap-2 px-6 pt-3 pb-6">
          <h1 :class="nameCls">{{ profile.display_name }}</h1>
          <p v-if="role" class="label !text-accent-text">{{ role }}</p>
        </div>
      </header>

      <header
        v-else
        v-bind="identity"
        :class="['relative overflow-hidden px-6 pt-12 pb-6', t.header === 'left' ? 'flex items-center gap-4 text-left' : 'grid min-h-[220px] justify-items-center gap-2 text-center']"
      >
        <svg v-if="t.decoration === 'rings'" class="pointer-events-none absolute -top-16 -right-16 size-60 text-accent" viewBox="0 0 240 240" fill="none" stroke="currentColor" aria-hidden="true">
          <circle v-for="[r, o] in rings" :key="r" cx="120" cy="120" :r="r" :stroke-opacity="o" />
        </svg>
        <img v-if="profile.brand?.logo_url" :src="profile.brand.logo_url" :alt="profile.brand.name" class="absolute top-4 left-4 h-8 w-auto" />
        <img v-if="profile.avatar_url" :src="profile.avatar_url" alt="" :class="['relative flex-none border-2 border-accent object-cover', t.header === 'left' ? '' : 'mb-2', avatarCls]" />
        <div v-else :class="['relative grid flex-none place-items-center border-2 border-accent bg-surface-2 font-display text-[34px] font-bold text-accent-text', t.header === 'left' ? '' : 'mb-2', avatarCls]" aria-hidden="true">
          {{ initials(profile.display_name) }}
        </div>
        <div :class="['relative grid min-w-0 gap-2', t.header === 'left' ? '' : 'justify-items-center']">
          <h1 :class="nameCls">{{ profile.display_name }}</h1>
          <p v-if="role" class="label !text-accent-text">{{ role }}</p>
        </div>
      </header>

      <div class="grid flex-1 content-start gap-6 px-4 pb-6">
        <div v-if="!profile.blocks || quick.length" class="grid gap-3">
          <!-- profil tanpa halaman bio: tombol simpan kontak tetap di sini; dengan halaman bio ia menjadi blok -->
          <SaveContactButton v-if="!profile.blocks" :href="profile.vcard_url" :name="profile.display_name" :preview="preview" :theme="t.mode" :vars="style" :class="primaryBtn" />
          <div v-if="quick.length" :class="['flex gap-3', t.header === 'left' ? 'justify-start' : 'justify-center']">
            <a
              v-for="q in quick"
              :key="q.key"
              :href="q.href"
              :aria-label="`${q.label} ${profile.display_name}`"
              :class="['grid min-h-16 min-w-0 max-w-[76px] flex-1 content-center justify-items-center gap-1 border border-line-strong bg-surface px-1 py-2 text-fg no-underline hover:bg-surface-2', corner]"
            >
              <component :is="q.icon" class="size-[22px]" aria-hidden="true" />
              <span class="text-xs leading-none text-muted" aria-hidden="true">{{ q.label }}</span>
            </a>
          </div>
        </div>

        <p v-if="profile.bio" :class="['whitespace-pre-line', t.header === 'center' || t.header === 'cover' ? 'text-center' : '']">{{ profile.bio }}</p>

        <!-- Blok bio (urutan bebas); profil tanpa halaman bio = hanya daftar kontak seperti sebelumnya -->
        <template v-for="(b, i) in blocks" :key="b.id">
          <Wrap :on="editable" :attrs="editable ? wrapAttrs(b, i) : null">
          <button v-if="editable" type="button" data-insert :class="[insertCls, '-top-4']" :aria-label="`Sisipkan blok sebelum blok ${i + 1}`" @click.stop="emit('insert', i)"><Plus class="size-4" /></button>
          <div v-if="b.placeholder" class="flex min-h-14 items-center gap-3 rounded-md border border-dashed border-line-strong px-4 py-3 text-sm text-muted">
            <BlockIcon :type="b.type" class="size-5 flex-none" /> <span>{{ BLOCK_META[b.type]?.label }} · lengkapi isinya di panel pengaturan</span>
          </div>
          <div v-else-if="b.type === 'contacts' && !profile.links.length && editable" class="flex min-h-14 items-center gap-3 rounded-md border border-dashed border-line-strong px-4 py-3 text-sm text-muted">
            <BlockIcon type="contacts" class="size-5 flex-none" /> <span>Kontak & tautan · isi di pengaturan halaman</span>
          </div>
          <ul v-else-if="b.type === 'contacts' && profile.links.length" :class="t.links === 'list' ? 'border-t border-line' : t.links === 'buttons' ? 'grid gap-3' : 'grid grid-cols-2 gap-3'">
            <li v-for="(l, i) in profile.links" :key="l.id || i" :class="t.links === 'grid' && profile.links.length % 2 && i === profile.links.length - 1 ? 'col-span-2' : ''">
              <ContactLink :link="l" :variant="t.links" :corner="corner" :preview="preview" @image="(x) => (qris = x)" />
            </li>
          </ul>
          <SaveContactButton v-else-if="b.type === 'save_contact'" :href="profile.vcard_url" :name="profile.display_name" :preview="preview" :theme="t.mode" :vars="style" :class="primaryBtn">
            <UserPlus class="size-5 flex-none" /> <span class="[overflow-wrap:anywhere]">{{ b.label }}</span>
          </SaveContactButton>
          <BioBlock v-else-if="b.type !== 'contacts'" :block="b" :theme="t" :corner="corner" :preview="preview" :owner="profile.display_name" />
          <span v-if="editable && b.hidden" class="absolute top-2 right-2 grid size-7 place-items-center rounded-full bg-surface-2 text-muted" title="Disembunyikan"><EyeOff class="size-4" /></span>
          <span v-if="editable && b.scheduled" :class="['absolute top-2 grid size-7 place-items-center rounded-full bg-surface-2', b.hidden ? 'right-10' : 'right-2', b.scheduled === 'live' ? 'text-ok' : 'text-warn']"
            :title="SCHEDULE_TITLE[b.scheduled]" :aria-label="SCHEDULE_TITLE[b.scheduled]"><Clock class="size-4" /></span>
          <button v-if="editable && i === blocks.length - 1" type="button" data-insert :class="[insertCls, '-bottom-4']" aria-label="Tambah blok di akhir" @click.stop="emit('insert', i + 1)"><Plus class="size-4" /></button>
          </Wrap>
        </template>
        <button v-if="editable && !blocks.length" type="button" class="flex min-h-14 cursor-pointer items-center justify-center gap-2 rounded-md border border-dashed border-line-strong text-sm text-muted hover:bg-surface-2"
          @click="emit('insert', 0)" @dragover.prevent="dropAt = 0" @drop="onDrop">
          <Plus class="size-5" /> Tambah blok pertama
        </button>

        <button class="cursor-pointer" v-if="profile.exchange" type="button" :class="secondaryBtn" @click="exchanging = true"><Users class="size-5" /> Tukar Kontak</button>
      </div>

      <footer class="grid justify-items-center gap-3 px-4 pt-6 pb-8 text-center">
        <span v-if="profile.event" class="label">Bertemu di {{ profile.event }}</span>
        <p class="label">Dibuat dengan <a :href="config.marketingUrl" class="!text-muted">TapCard</a></p>
      </footer>
    </main>

    <!-- QRIS: putih di atas gelap & sebesar mungkin agar mudah di-scan aplikasi pembayaran -->
    <div v-if="qris" class="fixed inset-0 z-50 grid place-items-center bg-scrim p-6" role="dialog" aria-modal="true" :aria-label="qris.label" @click="qris = null">
      <figure class="grid w-full max-w-sm gap-3 rounded-lg bg-bone-0 p-5 text-center text-ink-950">
        <img :src="qris.image" :alt="qris.label" class="w-full" />
        <figcaption class="text-sm">{{ qris.label }} · ketuk di luar untuk menutup</figcaption>
      </figure>
    </div>
    <ExchangeSheet v-if="exchanging" :profile="profile" :preview="preview" @close="exchanging = false" />
  </div>
</template>
