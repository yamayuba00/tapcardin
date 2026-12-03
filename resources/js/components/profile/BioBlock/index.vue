<script setup>
// Satu blok bio link versi publik (lihat App\Support\Bio\BioBlocks::present). Blok "contacts" dirender oleh
// PublicProfileView karena memakai daftar kontak profil. Iframe hanya dari asal yang diizinkan server (CSP frame-src).
// Tautan memakai `go` (redirect pencatat klik di server, analitik lanjutan) bila ada; `url` asli untuk ikon & target.
// Keamanan: semua isi pengguna dirender sebagai teks ({{ }}); tautan sudah disaring server (http/https/mailto/tel),
// tautan WhatsApp produk & embed peta dibangun server. Gambar memakai width/height asli agar tidak ada lompatan tata letak.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowUpRight, ChevronLeft, ChevronRight, ClipboardList, MapPin, MessageCircle, Quote } from 'lucide-vue-next'
import BioFormSheet from '@/components/profile/BioFormSheet/index.vue'
import BlockIcon from '@/components/bio/BlockIcon/index.vue'
import { DAYS, SOCIAL_NETWORKS, countdownParts, hoursStatus, rupiah } from '@/lib/bioBlocks'

const props = defineProps({
  block: { type: Object, required: true },
  theme: { type: Object, required: true },
  corner: { type: String, default: 'rounded-md' },
  preview: Boolean,
  owner: { type: String, default: '' }, // nama pemilik (teks persetujuan formulir)
})
const formOpen = ref(false)

const isExternal = (url) => /^https?:/i.test(url ?? '')
const external = computed(() => isExternal(props.block.url))
const box = computed(() => (props.corner === 'rounded-full' ? 'rounded-lg' : props.corner)) // kartu & media: kapsul terlalu bulat
const buttonCls = computed(() => [
  'flex min-h-14 w-full items-center justify-center gap-2 px-6 text-center text-base font-semibold no-underline transition-opacity',
  props.corner,
  props.block.style === 'secondary'
    ? 'border border-line-strong bg-surface text-fg hover:bg-surface-2'
    : props.theme.button === 'solid' ? 'bg-accent text-accent-ink hover:opacity-90' : 'border-2 border-accent text-accent-text hover:bg-surface-2',
  props.preview && props.block.type === 'button' ? 'pointer-events-none' : '',
])
const link = (url) => (props.preview ? undefined : url || undefined)
const linkAttrs = (url) => (isExternal(url) ? { target: '_blank', rel: 'noopener nofollow' } : {})
const frameStyle = computed(() => (props.block.ratio ? { aspectRatio: props.block.ratio } : { height: `${props.block.height}px` }))
const PROVIDER = { youtube: 'YouTube', vimeo: 'Vimeo', tiktok: 'TikTok', spotify: 'Spotify' }
const NETWORK = Object.fromEntries(SOCIAL_NETWORKS.map((n) => [n.key, n.label]))

// ── carousel (galeri & testimoni): scroll-snap bawaan browser; tombol geser untuk mouse & keyboard ──
const track = ref(null)
const slide = ref(0)
const slides = computed(() => (['gallery', 'testimonial'].includes(props.block.type) ? props.block.items.length : 0))
function onScroll() {
  const el = track.value
  if (el?.firstElementChild) slide.value = Math.round(el.scrollLeft / (el.firstElementChild.offsetWidth + 12))
}
function go(d) {
  const el = track.value
  if (!el?.firstElementChild) return
  const i = Math.min(Math.max(slide.value + d, 0), slides.value - 1)
  el.scrollTo({ left: i * (el.firstElementChild.offsetWidth + 12), behavior: 'smooth' })
}

// ── hitung mundur ──
const now = ref(Date.now())
let timer = null
onMounted(() => {
  if (props.block.type === 'countdown' || props.block.type === 'hours') timer = setInterval(() => (now.value = Date.now()), 1000)
})
onBeforeUnmount(() => clearInterval(timer))
const left = computed(() => (props.block.type === 'countdown' ? countdownParts(props.block.target, now.value) : null))
const hours = computed(() => (props.block.type === 'hours' ? hoursStatus(props.block.days, new Date(now.value)) : null))
const targetLabel = computed(() => (props.block.type === 'countdown'
  ? new Date(props.block.target).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }) + ' WIB' : ''))
</script>

<template>
  <a v-if="block.type === 'button'" :href="link(block.go || block.url)" v-bind="linkAttrs(block.url)" :class="buttonCls">
    <span class="[overflow-wrap:anywhere]">{{ block.label }}</span>
    <ArrowUpRight v-if="external" class="size-5 flex-none" aria-hidden="true" />
  </a>

  <!-- formulir: tombol membuka lembar isian (di preview editor tetap bisa dicoba, tanpa mengirim) -->
  <template v-else-if="block.type === 'form'">
    <button type="button" :class="['cursor-pointer', buttonCls]" @click="formOpen = true">
      <ClipboardList class="size-5 flex-none" aria-hidden="true" /><span class="[overflow-wrap:anywhere]">{{ block.label }}</span>
    </button>
    <BioFormSheet v-if="formOpen" :block="block" :owner="owner" :preview="preview" @close="formOpen = false" />
  </template>

  <section v-else-if="block.type === 'text'" :class="['grid gap-2', block.align === 'center' ? 'text-center' : '']">
    <h2 v-if="block.title" class="text-xl leading-tight font-bold [overflow-wrap:anywhere]">{{ block.title }}</h2>
    <p v-if="block.body" class="whitespace-pre-line [overflow-wrap:anywhere]">{{ block.body }}</p>
  </section>

  <h2 v-else-if="block.type === 'heading'" :class="['font-bold leading-tight [overflow-wrap:anywhere]', block.size === 'md' ? 'text-lg' : 'text-2xl', block.align === 'center' ? 'text-center' : '']">
    {{ block.text }}
  </h2>

  <div v-else-if="block.type === 'video'" :class="['overflow-hidden border border-line bg-surface-2', box]">
    <iframe
      :src="block.embed_url"
      :title="`Video ${PROVIDER[block.provider] ?? ''}`"
      class="block w-full"
      :style="frameStyle"
      loading="lazy"
      allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture"
      allowfullscreen
      referrerpolicy="strict-origin-when-cross-origin"
      sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"
    ></iframe>
  </div>

  <!-- grid: 2–3 petak berdampingan -->
  <ul v-else-if="block.type === 'grid'" :class="['grid gap-3', block.columns === 3 ? 'grid-cols-3' : 'grid-cols-2']">
    <li v-for="(it, i) in block.items" :key="i" class="min-w-0">
      <a
        :href="link(it.go || it.url)"
        v-bind="linkAttrs(it.url)"
        :class="['grid min-h-24 content-center justify-items-center gap-2 border border-line-strong bg-surface p-3 text-center text-fg no-underline hover:bg-surface-2', box, preview ? 'pointer-events-none' : '']"
      >
        <BlockIcon :grid="it.icon" class="size-6 text-accent-text" />
        <span :class="['leading-tight font-semibold break-words hyphens-auto', block.columns === 3 ? 'text-[13px]' : 'text-sm']" lang="id">{{ it.label }}</span>
      </a>
    </li>
  </ul>

  <component
    :is="block.url && !preview ? 'a' : 'figure'"
    v-else-if="block.type === 'image'"
    :href="block.url && !preview ? (block.go || block.url) : undefined"
    v-bind="block.url && !preview ? linkAttrs(block.url) : {}"
    :class="['block overflow-hidden border border-line bg-surface-2', box]"
  >
    <img :src="block.image.url" :srcset="block.image.srcset" sizes="(min-width: 480px) 480px, 100vw" :width="block.image.w" :height="block.image.h" :alt="block.alt" loading="lazy" decoding="async" class="block h-auto w-full" />
  </component>

  <section v-else-if="block.type === 'gallery' || block.type === 'testimonial'" class="grid gap-2" :aria-label="block.type === 'gallery' ? 'Galeri' : 'Testimoni'" aria-roledescription="carousel">
    <div ref="track" class="flex snap-x snap-mandatory gap-3 overflow-x-auto overscroll-x-contain scrollbar-none" tabindex="0" @scroll.passive="onScroll">
      <template v-if="block.type === 'gallery'">
        <figure v-for="(img, i) in block.items" :key="i" :class="['w-[85%] flex-none snap-center overflow-hidden border border-line bg-surface-2', block.items.length === 1 ? '!w-full' : '', box]" :aria-label="`Gambar ${i + 1} dari ${block.items.length}`">
          <img :src="img.url" :srcset="img.srcset" sizes="(min-width: 480px) 480px, 100vw" :width="img.w" :height="img.h" :alt="img.alt" loading="lazy" decoding="async" class="block aspect-[4/3] h-auto w-full object-cover" />
        </figure>
      </template>
      <template v-else>
        <figure v-for="(t, i) in block.items" :key="i" :class="['grid w-[85%] flex-none snap-center content-between gap-4 border border-line bg-surface p-5', block.items.length === 1 ? '!w-full' : '', box]" :aria-label="`Testimoni ${i + 1} dari ${block.items.length}`">
          <blockquote class="grid gap-2">
            <Quote class="size-6 text-accent-text" aria-hidden="true" />
            <p class="whitespace-pre-line [overflow-wrap:anywhere]">{{ t.quote }}</p>
          </blockquote>
          <figcaption class="grid">
            <span class="font-semibold [overflow-wrap:anywhere]">{{ t.name }}</span>
            <span v-if="t.role" class="text-sm text-muted [overflow-wrap:anywhere]">{{ t.role }}</span>
          </figcaption>
        </figure>
      </template>
    </div>
    <div v-if="slides > 1" class="flex items-center justify-between gap-2">
      <span class="text-sm text-muted" aria-live="polite">{{ slide + 1 }} / {{ slides }}</span>
      <div class="flex gap-2">
        <button type="button" class="grid size-10 cursor-pointer place-items-center rounded-full border border-line-strong bg-surface text-fg disabled:opacity-40" :disabled="slide === 0" aria-label="Sebelumnya" @click="go(-1)"><ChevronLeft class="size-5" /></button>
        <button type="button" class="grid size-10 cursor-pointer place-items-center rounded-full border border-line-strong bg-surface text-fg disabled:opacity-40" :disabled="slide >= slides - 1" aria-label="Berikutnya" @click="go(1)"><ChevronRight class="size-5" /></button>
      </div>
    </div>
  </section>

  <ul v-else-if="block.type === 'social'" class="flex flex-wrap justify-center gap-3" aria-label="Media sosial">
    <li v-for="(s, i) in block.items" :key="i">
      <a :href="link(s.go || s.url)" v-bind="linkAttrs(s.url)" :aria-label="NETWORK[s.network] ?? s.network" :title="NETWORK[s.network]"
        :class="['grid size-12 place-items-center rounded-full border border-line-strong bg-surface text-fg hover:bg-surface-2', preview ? 'pointer-events-none' : '']">
        <BlockIcon :social="s.network" class="size-5" />
      </a>
    </li>
  </ul>

  <ul v-else-if="block.type === 'product'" class="grid grid-cols-2 gap-3">
    <li v-for="(p, i) in block.items" :key="i" :class="['grid min-w-0 content-start overflow-hidden border border-line bg-surface', box, block.items.length % 2 && i === block.items.length - 1 ? 'col-span-2' : '']">
      <img v-if="p.image" :src="p.image.url" :srcset="p.image.srcset" sizes="(min-width: 480px) 240px, 50vw" :width="p.image.w" :height="p.image.h" :alt="p.name" loading="lazy" decoding="async" class="block aspect-square h-auto w-full bg-surface-2 object-cover" />
      <div class="grid gap-1 p-3">
        <span class="font-semibold leading-tight [overflow-wrap:anywhere]">{{ p.name }}</span>
        <span v-if="p.price !== null" class="text-sm font-semibold text-accent-text">{{ rupiah(p.price) }}</span>
        <span v-if="p.note" class="text-sm text-muted [overflow-wrap:anywhere]">{{ p.note }}</span>
        <a :href="link(p.go || p.order_url)" target="_blank" rel="noopener nofollow"
          :class="['mt-2 flex min-h-11 items-center justify-center gap-1.5 bg-accent px-3 text-sm font-semibold text-accent-ink no-underline hover:opacity-90', corner, preview ? 'pointer-events-none' : '']">
          <MessageCircle class="size-4 flex-none" aria-hidden="true" /> <span class="truncate">{{ block.button }}</span>
        </a>
      </div>
    </li>
  </ul>

  <section v-else-if="block.type === 'map'" :class="['grid overflow-hidden border border-line bg-surface', box]" :aria-label="block.label || 'Lokasi'">
    <iframe
      :src="block.embed_url"
      :title="`Peta ${block.label || block.address}`"
      class="block h-60 w-full border-0 bg-surface-2"
      loading="lazy"
      referrerpolicy="strict-origin-when-cross-origin"
      sandbox="allow-scripts allow-same-origin allow-popups"
    ></iframe>
    <div class="flex items-start gap-3 p-3">
      <MapPin class="mt-0.5 size-5 flex-none text-accent-text" aria-hidden="true" />
      <div class="grid min-w-0 flex-1 gap-0.5">
        <span v-if="block.label" class="font-semibold [overflow-wrap:anywhere]">{{ block.label }}</span>
        <span class="text-sm text-muted [overflow-wrap:anywhere]">{{ block.address }}</span>
        <a :href="link(block.go || block.open_url)" target="_blank" rel="noopener" :class="['w-fit text-sm font-semibold text-accent-text', preview ? 'pointer-events-none' : '']">Buka di Google Maps</a>
      </div>
    </div>
  </section>

  <section v-else-if="block.type === 'faq'" class="grid gap-2" aria-label="Tanya jawab">
    <details v-for="(f, i) in block.items" :key="i" :class="['group border border-line bg-surface', box]">
      <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-semibold [&::-webkit-details-marker]:hidden">
        <span class="[overflow-wrap:anywhere]">{{ f.q }}</span>
        <ChevronRight class="size-5 flex-none transition-transform group-open:rotate-90" aria-hidden="true" />
      </summary>
      <p class="px-4 pb-4 whitespace-pre-line text-muted [overflow-wrap:anywhere]">{{ f.a }}</p>
    </details>
  </section>

  <section v-else-if="block.type === 'pricing'" :class="['grid divide-y divide-line border border-line bg-surface', box]" aria-label="Daftar harga">
    <div v-for="(it, i) in block.items" :key="i" class="flex items-start justify-between gap-4 px-4 py-3">
      <div class="min-w-0">
        <p class="font-semibold [overflow-wrap:anywhere]">{{ it.name }}</p>
        <p v-if="it.note" class="text-sm text-muted [overflow-wrap:anywhere]">{{ it.note }}</p>
      </div>
      <p class="flex-none text-right font-semibold text-accent-text">{{ it.price === null ? 'Hubungi kami' : rupiah(it.price) }}<span v-if="it.unit && it.price !== null" class="text-sm font-normal text-muted"> {{ it.unit }}</span></p>
    </div>
  </section>

  <section v-else-if="block.type === 'hours'" :class="['grid gap-2 border border-line bg-surface p-4', box]" aria-label="Jam buka">
    <p :class="['text-sm font-semibold', hours.open ? 'text-ok' : 'text-muted']">{{ hours.label }}</p>
    <dl class="grid gap-1 text-sm">
      <div v-for="(d, i) in block.days" :key="i" :class="['flex justify-between gap-3', i === hours.today && 'font-semibold']">
        <dt>{{ DAYS[i] }}</dt>
        <dd class="font-mono tabular-nums">{{ d.closed ? 'Libur' : `${d.open} – ${d.close}` }}</dd>
      </div>
    </dl>
    <p v-if="block.note" class="text-sm text-muted [overflow-wrap:anywhere]">{{ block.note }}</p>
  </section>

  <section v-else-if="block.type === 'countdown'" :class="['grid justify-items-center gap-3 border border-line bg-surface p-5 text-center', box]" :aria-label="block.label || 'Hitung mundur'">
    <span v-if="block.label" class="label !text-accent-text">{{ block.label }}</span>
    <p v-if="left.ended" class="text-xl font-bold">{{ block.ended }}</p>
    <div v-else class="grid w-full grid-cols-4 gap-2" role="timer" :aria-label="`${left.days} hari ${left.hours} jam ${left.minutes} menit lagi`">
      <div v-for="[n, u] in [[left.days, 'hari'], [left.hours, 'jam'], [left.minutes, 'menit'], [left.seconds, 'detik']]" :key="u" :class="['grid gap-0.5 bg-surface-2 py-3', corner === 'rounded-full' ? 'rounded-md' : corner]">
        <span class="font-mono text-2xl leading-none font-bold tabular-nums" aria-hidden="true">{{ String(n).padStart(2, '0') }}</span>
        <span class="text-xs text-muted" aria-hidden="true">{{ u }}</span>
      </div>
    </div>
    <span class="text-sm text-muted">{{ targetLabel }}</span>
  </section>

  <hr v-else-if="block.type === 'divider' && block.style === 'line'" class="border-line" />
  <div v-else-if="block.type === 'divider'" class="h-4" aria-hidden="true"></div>
</template>
