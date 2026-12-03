// Blok bio link: katalog jenis, nilai awal, dan bentuk publik untuk preview langsung di editor.
// Pengurai video, tautan, peta, dan tanggal hitung mundur harus sama dengan App\Support\Bio\BioBlocks (server tetap memvalidasi saat simpan).
// Semua teks blok dirender sebagai teks ({{ }}), tidak pernah sebagai HTML.

export const MAX_PAGES = 3
export const MAX_BLOCKS = 30

export const SAVE_LABEL = 'Simpan ke Kontak HP'
/** Blok yang cukup satu per halaman (sama dengan BioBlocks::SINGLE). */
export const SINGLE = ['save_contact', 'contacts']

// `group` = kelompok di pustaka blok builder; urutan = urutan tampil
export const BLOCK_GROUPS = ['Dasar', 'Media', 'Jualan & kontak', 'Kepercayaan']
export const BLOCK_TYPES = [
  { type: 'heading', group: 'Dasar', label: 'Judul bagian', hint: 'Pemisah bagian, mis. "Layanan"' },
  { type: 'text', group: 'Dasar', label: 'Teks', hint: 'Tentang saya, layanan, penjelasan' },
  { type: 'button', group: 'Dasar', label: 'Tombol', hint: 'Ajak kolaborasi, minta penawaran, booking' },
  { type: 'grid', group: 'Dasar', label: 'Grid tombol', hint: '2–3 petak berdampingan dengan ikon' },
  { type: 'divider', group: 'Dasar', label: 'Pemisah', hint: 'Garis atau jarak antar bagian' },
  { type: 'image', group: 'Media', label: 'Gambar', hint: 'Satu banner, bisa diberi tautan' },
  { type: 'gallery', group: 'Media', label: 'Galeri', hint: 'Hingga 10 gambar, bisa digeser' },
  { type: 'video', group: 'Media', label: 'Video / musik', hint: 'YouTube, TikTok, Vimeo, Spotify' },
  { type: 'map', group: 'Media', label: 'Peta lokasi', hint: 'Google Maps dari alamat Anda' },
  { type: 'save_contact', group: 'Jualan & kontak', label: 'Simpan kontak', hint: 'Pengunjung menyimpan nomor Anda (cukup satu)' },
  { type: 'contacts', group: 'Jualan & kontak', label: 'Kontak & tautan', hint: 'Daftar dari bagian Kontak (cukup satu)' },
  { type: 'social', group: 'Jualan & kontak', label: 'Ikon sosial', hint: 'Deret ikon Instagram, TikTok, dll.' },
  { type: 'product', group: 'Jualan & kontak', label: 'Katalog produk', hint: 'Foto, harga, tombol "Pesan via WA"' },
  { type: 'pricing', group: 'Jualan & kontak', label: 'Daftar harga', hint: 'Layanan & tarif tanpa foto, mis. paket jasa' },
  { type: 'form', group: 'Jualan & kontak', label: 'Formulir', hint: 'Pertanyaan Anda sendiri; jawaban masuk ke Koneksi' },
  { type: 'testimonial', group: 'Kepercayaan', label: 'Testimoni', hint: 'Kartu ulasan yang bisa digeser' },
  { type: 'faq', group: 'Kepercayaan', label: 'Tanya jawab', hint: 'Pertanyaan yang sering ditanyakan' },
  { type: 'hours', group: 'Kepercayaan', label: 'Jam buka', hint: 'Jadwal mingguan, tampil buka/tutup saat ini' },
  { type: 'countdown', group: 'Kepercayaan', label: 'Hitung mundur', hint: 'Menuju promo, event, atau peluncuran' },
]
export const BLOCK_META = Object.fromEntries(BLOCK_TYPES.map((t) => [t.type, t]))

/** Urutan hari di blok Jam buka (indeks 0 = Senin). */
export const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu']
export const MAX_GALLERY = 10
export const MAX_ITEMS = 12
export const MAX_FAQ = 20
export const PRODUCT_MESSAGE = 'Halo, saya mau pesan {produk}.'
export const PRODUCT_BUTTON = 'Pesan via WA'
export const COUNTDOWN_ENDED = 'Acara sudah dimulai'
// sama dengan BioBlocks::GRID_ICONS / SOCIAL (komponen ikon dipetakan di components/bio/BlockIcon)
export const GRID_ICONS = ['link', 'globe', 'shopping-bag', 'calendar', 'phone', 'mail', 'map-pin', 'message-circle', 'star', 'gift', 'book-open', 'briefcase', 'camera', 'music', 'play', 'file-text', 'heart', 'store']
export const SOCIAL_NETWORKS = [
  { key: 'instagram', label: 'Instagram', placeholder: 'username' },
  { key: 'tiktok', label: 'TikTok', placeholder: 'username' },
  { key: 'youtube', label: 'YouTube', placeholder: 'nama kanal (@…)' },
  { key: 'facebook', label: 'Facebook', placeholder: 'username halaman' },
  { key: 'linkedin', label: 'LinkedIn', placeholder: 'username (linkedin.com/in/…)' },
  { key: 'x', label: 'X / Twitter', placeholder: 'username' },
  { key: 'threads', label: 'Threads', placeholder: 'username' },
  { key: 'github', label: 'GitHub', placeholder: 'username' },
  { key: 'telegram', label: 'Telegram', placeholder: 'username' },
  { key: 'whatsapp', label: 'WhatsApp', placeholder: '0812…' },
  { key: 'email', label: 'Email', placeholder: 'nama@domain.com' },
  { key: 'website', label: 'Situs web', placeholder: 'https://…' },
]

export const MAX_FIELDS = 12
export const FORM_SUCCESS = 'Terima kasih! Pesan Anda sudah terkirim.'
// jenis isian formulir (sama dengan BioBlocks::FIELD_TYPES) — tanpa unggah file/gambar
export const FIELD_TYPES = [
  { type: 'text', label: 'Teks singkat' },
  { type: 'textarea', label: 'Paragraf' },
  { type: 'email', label: 'Email' },
  { type: 'phone', label: 'No. telepon / WA' },
  { type: 'number', label: 'Angka' },
  { type: 'select', label: 'Pilihan (satu)' },
  { type: 'multi', label: 'Pilihan ganda' },
  { type: 'date', label: 'Tanggal' },
]
export const hasOptions = (type) => type === 'select' || type === 'multi'

const key = () => crypto.randomUUID()

/** Pertanyaan baru; `id` diisi server saat disimpan (kunci lokal untuk daftar di editor). */
export function newField(type = 'text') {
  return { id: '', key: key(), type, label: '', required: false, options: hasOptions(type) ? ['', ''] : [], placeholder: '' }
}

const ITEM = {
  grid: { label: '', url: '', icon: 'link' },
  social: { network: 'instagram', value: '' },
  product: { name: '', price: '', note: '', image: null },
  faq: { q: '', a: '' },
  pricing: { name: '', price: '', unit: '', note: '' },
  testimonial: { name: '', role: '', quote: '' },
}

/** Butir baru untuk daftar dalam blok (grid, sosial, produk, FAQ, testimoni). */
export function newItem(type) {
  return { ...structuredClone(ITEM[type]), key: key() }
}

export function newBlock(type) {
  const data = {
    button: { label: '', url: '', style: 'primary' },
    text: { title: '', body: '', align: 'left' },
    video: { url: '' },
    divider: { style: 'line' },
    contacts: {},
    save_contact: { label: SAVE_LABEL },
    form: { label: '', style: 'primary', title: '', description: '', success: '', contact: 'both', fields: [], autoreply: { ...AUTOREPLY } },
    heading: { text: '', size: 'lg', align: 'left' },
    grid: { columns: 2, items: [ITEM.grid, ITEM.grid] },
    image: { image: null, alt: '', url: '' },
    gallery: { items: [] },
    social: { items: [ITEM.social] },
    product: { whatsapp: '', message: '', button: '', items: [ITEM.product] },
    map: { address: '', label: '' },
    faq: { items: [ITEM.faq] },
    testimonial: { items: [ITEM.testimonial] },
    countdown: { label: '', target: '', ended: '' },
    pricing: { items: [ITEM.pricing] },
    hours: { days: DAYS.map((d, i) => ({ closed: i === 6, open: '09:00', close: '17:00' })), note: '' },
  }[type]
  const d = structuredClone(data)
  if (Array.isArray(d.items)) d.items = d.items.map((it) => ({ ...it, key: key() }))
  return { id: null, key: key(), type, is_visible: true, show_from: '', show_until: '', data: d }
}

/** Balasan otomatis formulir (Pro+): subjek + isi teks biasa. */
export const AUTOREPLY = { enabled: false, subject: '', body: '' }
export const AUTOREPLY_SUBJECT = 120
export const AUTOREPLY_BODY = 2000

/** Isian jadwal (`YYYY-MM-DDTHH:mm`, WIB) → milidetik, atau null. */
export function wibTime(v) {
  if (!v || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(v)) return null
  const t = Date.parse(`${v}:00+07:00`)
  return Number.isNaN(t) ? null : t
}

/** Status jadwal tampil blok: null (tanpa jadwal) | 'upcoming' | 'live' | 'ended' — sama dengan App\Support\Bio\BlockSchedule. */
export function scheduleState(b, now = Date.now()) {
  const from = wibTime(b.show_from)
  const until = wibTime(b.show_until)
  if (from === null && until === null) return null
  if (from !== null && now < from) return 'upcoming'
  if (until !== null && now >= until) return 'ended'
  return 'live'
}

/** Ringkasan jadwal untuk badge, mis. "Tampil 1 Des 09.00 – 31 Des 23.59". */
export function scheduleLabel(b) {
  const fmt = (v) => new Date(wibTime(v)).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' })
  const from = wibTime(b.show_from) !== null ? fmt(b.show_from) : null
  const until = wibTime(b.show_until) !== null ? fmt(b.show_until) : null
  if (from && until) return `${from} – ${until} WIB`
  if (from) return `Mulai ${from} WIB`
  if (until) return `Sampai ${until} WIB`
  return ''
}

/** Blok baru dengan isi awal (templat bagian). */
export function filledBlock(type, data) {
  const b = newBlock(type)
  b.data = { ...b.data, ...structuredClone(data) }
  if (Array.isArray(b.data.items)) b.data.items = b.data.items.map((it) => ({ ...(ITEM[type] ?? {}), ...it, key: key() }))
  if (type === 'form') b.data.fields = b.data.fields.map((f) => ({ ...newField(f.type), ...f, key: key() }))
  return b
}

// ── Templat bagian: sekumpulan blok berisi contoh teks umum (ganti dengan milik Anda) ──
export const SECTION_TEMPLATES = [
  {
    key: 'konsultan', label: 'Konsultan', hint: 'Layanan, FAQ, testimoni, formulir jadwal',
    blocks: [
      ['heading', { text: 'Layanan saya', size: 'lg', align: 'left' }],
      ['text', { title: '', body: 'Ceritakan singkat keahlian Anda dan siapa yang Anda bantu. Contoh: membantu usaha kecil merapikan keuangan dan pajak.', align: 'left' }],
      ['faq', { items: [{ q: 'Berapa lama konsultasi awal?', a: 'Sekitar 30 menit lewat panggilan video atau tatap muka.' }, { q: 'Apakah konsultasi awal berbayar?', a: 'Tulis kebijakan Anda di sini, mis. gratis untuk pertemuan pertama.' }] }],
      ['testimonial', { items: [{ name: 'Nama klien', role: 'Pemilik usaha', quote: 'Tulis testimoni klien Anda di sini.' }] }],
      ['form', { label: 'Jadwalkan konsultasi', title: 'Jadwalkan konsultasi', description: 'Isi singkat kebutuhan Anda, saya balas secepatnya.', fields: [
        { type: 'select', label: 'Topik', required: true, options: ['Keuangan', 'Pajak', 'Lainnya'] }, { type: 'date', label: 'Tanggal yang diinginkan' },
      ] }],
    ],
  },
  {
    key: 'umkm', label: 'UMKM', hint: 'Katalog produk, sosial, lokasi toko',
    blocks: [
      ['heading', { text: 'Produk unggulan', size: 'lg', align: 'center' }],
      ['product', { whatsapp: '', message: PRODUCT_MESSAGE, button: PRODUCT_BUTTON, items: [{ name: 'Nama produk 1', price: '25000', note: 'Keterangan singkat' }, { name: 'Nama produk 2', price: '40000', note: 'Keterangan singkat' }] }],
      ['social', { items: [{ network: 'instagram', value: 'namatoko' }, { network: 'tiktok', value: 'namatoko' }] }],
      ['map', { address: 'Jl. Contoh No. 1, Kota Anda', label: 'Toko kami' }],
    ],
  },
  {
    key: 'kreator', label: 'Kreator', hint: 'Sosial, grid tautan, testimoni brand, ajak kolaborasi',
    blocks: [
      ['social', { items: [{ network: 'instagram', value: 'namaanda' }, { network: 'tiktok', value: 'namaanda' }, { network: 'youtube', value: 'namaanda' }] }],
      ['grid', { columns: 3, items: [{ label: 'Portofolio', url: 'https://contoh.com/portofolio', icon: 'camera' }, { label: 'Rate card', url: 'https://contoh.com/rate', icon: 'file-text' }, { label: 'Toko', url: 'https://contoh.com/toko', icon: 'shopping-bag' }] }],
      ['testimonial', { items: [{ name: 'Nama brand', role: 'Kampanye 2026', quote: 'Tulis kesan brand yang pernah bekerja sama.' }] }],
      ['form', { label: 'Ajak kolaborasi', title: 'Ajak kolaborasi', description: 'Ceritakan rencana kampanye Anda.', fields: [
        { type: 'text', label: 'Nama brand', required: true }, { type: 'select', label: 'Jenis kerja sama', options: ['Endorse', 'Review', 'Event'] },
      ] }],
    ],
  },
  {
    key: 'event', label: 'Event', hint: 'Hitung mundur, lokasi, tombol daftar',
    blocks: [
      ['countdown', { label: 'Acara dimulai dalam', target: '', ended: COUNTDOWN_ENDED }],
      ['heading', { text: 'Detail acara', size: 'md', align: 'left' }],
      ['text', { title: '', body: 'Tulis jadwal, pembicara, dan apa yang akan didapat peserta.', align: 'left' }],
      ['map', { address: 'Gedung Contoh, Jl. Contoh No. 1, Kota Anda', label: 'Lokasi acara' }],
      ['button', { label: 'Daftar sekarang', url: 'https://contoh.com/daftar', style: 'primary' }],
    ],
  },
]
export const templateBlocks = (tpl) => tpl.blocks.map(([type, data]) => filledBlock(type, data))

/** Tautan pengguna untuk preview — aturan sama dengan BioBlocks::link (http/https/mailto/tel saja). */
export function safeLink(input) {
  const v = String(input ?? '').trim()
  if (!v || v.length > 500) return null
  if (/^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i.test(v) || /^tel:\+?[0-9][0-9 ()-]{4,20}$/i.test(v)) return v
  const withScheme = /^[a-z][a-z0-9+.-]*:/i.test(v) ? v : `https://${v}`
  let u
  try { u = new URL(withScheme) } catch { return null }
  if (!['http:', 'https:'].includes(u.protocol) || !u.hostname.includes('.') || u.username) return null
  return withScheme
}

/** Sama dengan BioBlocks::mapUrls. */
export function mapUrls(address) {
  const q = encodeURIComponent(address)
  return { embed_url: `https://www.google.com/maps?q=${q}&output=embed`, open_url: `https://www.google.com/maps/search/?api=1&query=${q}` }
}

/** "2027-01-15T19:30" (WIB) → ISO dengan zona, atau null bila tidak valid. */
export function countdownTarget(local) {
  const s = String(local ?? '')
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(s)) return null
  const iso = `${s}:00+07:00`
  const t = Date.parse(iso)
  if (Number.isNaN(t)) return null
  // tolak tanggal yang "meluber" (30 Feb → 2 Mar): cocokkan ulang dalam WIB
  return new Date(t + 7 * 3600e3).toISOString().slice(0, 16) === s ? iso : null
}

/** Sisa waktu hitung mundur → { days, hours, minutes, seconds, ended }. */
export function countdownParts(targetIso, now = Date.now()) {
  const left = Math.max(0, Math.floor((Date.parse(targetIso) - now) / 1000))
  return { days: Math.floor(left / 86400), hours: Math.floor((left % 86400) / 3600), minutes: Math.floor((left % 3600) / 60), seconds: left % 60, ended: left === 0 }
}

/** 150000 → "Rp150.000". */
/** Status buka/tutup saat ini (WIB) dari 7 hari jadwal: {open, today, label}. */
export function hoursStatus(days, now = new Date()) {
  const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', weekday: 'short', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(now).map((x) => [x.type, x.value]))
  const i = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(p.weekday)
  const mins = Number(p.hour) * 60 + Number(p.minute)
  const toM = (t) => Number(t.slice(0, 2)) * 60 + Number(t.slice(3))
  const d = days[i]
  const open = !!d && !d.closed && mins >= toM(d.open) && mins < toM(d.close)
  return { today: i, open, label: open ? `Buka sekarang · tutup ${d.close}` : 'Tutup sekarang' }
}
export const rupiah = (n) => (n === null || n === undefined || n === '' ? '' : `Rp${Number(n).toLocaleString('id-ID')}`)

const YT_ID = /^[A-Za-z0-9_-]{11}$/

/** @returns {{provider:string,id:string,kind:string}|null} */
export function parseVideo(input) {
  let u
  try { u = new URL(String(input ?? '').trim()) } catch { return null }
  if (!['http:', 'https:'].includes(u.protocol)) return null
  const host = u.hostname.toLowerCase().replace(/^(www|m|music)\./, '')
  const path = u.pathname
  const yt = (id, kind = 'video') => (YT_ID.test(id ?? '') ? { provider: 'youtube', id, kind } : null)
  let m
  if (host === 'youtu.be') return yt(path.replace(/^\/+/, '').split('/')[0])
  if (host === 'youtube.com' || host === 'youtube-nocookie.com') {
    if (path === '/watch') return yt(u.searchParams.get('v'))
    if ((m = path.match(/^\/shorts\/([^/]+)/))) return yt(m[1], 'short')
    if ((m = path.match(/^\/(embed|live)\/([^/]+)/))) return yt(m[2])
    return null
  }
  if (host === 'vimeo.com') return (m = path.match(/^\/(?:.*\/)?(\d{6,12})\/?$/)) ? { provider: 'vimeo', id: m[1], kind: 'video' } : null
  if (host === 'player.vimeo.com') return (m = path.match(/^\/video\/(\d{6,12})\/?$/)) ? { provider: 'vimeo', id: m[1], kind: 'video' } : null
  if (host === 'tiktok.com') return (m = path.match(/^\/@[^/]+\/video\/(\d{10,25})\/?$/)) ? { provider: 'tiktok', id: m[1], kind: 'video' } : null
  if (host === 'open.spotify.com') {
    m = path.match(/^\/(?:intl-[a-z-]+\/)?(track|album|playlist|episode|show|artist)\/([A-Za-z0-9]{22})\/?$/)
    return m ? { provider: 'spotify', id: m[2], kind: m[1] } : null
  }
  return null
}

export function embedOf({ provider, id, kind }) {
  switch (provider) {
    case 'youtube': return { embed_url: `https://www.youtube-nocookie.com/embed/${id}`, ratio: kind === 'short' ? '9/16' : '16/9', height: null }
    case 'vimeo': return { embed_url: `https://player.vimeo.com/video/${id}`, ratio: '16/9', height: null }
    case 'tiktok': return { embed_url: `https://www.tiktok.com/embed/v2/${id}`, ratio: null, height: 740 }
    case 'spotify': return { embed_url: `https://open.spotify.com/embed/${kind}/${id}`, ratio: null, height: ['track', 'episode'].includes(kind) ? 152 : 352 }
    default: return null
  }
}

/** Data blok dari server → bentuk yang aman diedit (pertanyaan & butir daftar selalu punya key; nilai kosong terisi). */
export function editableData(type, data) {
  const d = structuredClone(data ?? {})
  if (type === 'form') {
    d.fields = (d.fields ?? []).map((f) => ({ key: f.id, placeholder: '', ...f, options: f.options ?? [] }))
    for (const k of ['title', 'description', 'success']) d[k] ??= ''
    d.autoreply = { ...AUTOREPLY, ...(d.autoreply ?? {}) }
  }
  if (Array.isArray(d.items)) d.items = d.items.map((it) => ({ ...(ITEM[type] ?? {}), ...it, key: key() }))
  if (type === 'product') {
    d.items = d.items.map((it) => ({ ...it, price: it.price ?? '' }))
    d.message ??= ''
    d.button ??= ''
  }
  if (type === 'image') {
    d.url ??= ''
    d.alt ??= ''
  }
  if (type === 'map') d.label ??= ''
  return d
}

const imgOf = (i) => (i?.url ? { url: i.url, w: i.w || 1200, h: i.h || 800 } : null)

/** Blok editor → bentuk publik (sama dengan BioBlocks::present). Blok yang belum lengkap tidak ditampilkan. */
export function presentBlock(b) {
  const d = b.data ?? {}
  const base = { id: b.id ?? b.key, type: b.type }
  switch (b.type) {
    case 'button': return d.label?.trim() ? { ...base, label: d.label.trim(), url: d.url, style: d.style } : null
    case 'text': return d.title?.trim() || d.body?.trim() ? { ...base, title: d.title?.trim() ?? '', body: d.body?.trim() ?? '', align: d.align } : null
    case 'video': {
      const v = parseVideo(d.url)
      return v ? { ...base, provider: v.provider, ...embedOf(v) } : null
    }
    case 'divider': return { ...base, style: d.style }
    case 'contacts': return base
    case 'save_contact': return { ...base, label: d.label?.trim() || SAVE_LABEL }
    case 'form': {
      const label = d.label?.trim()
      if (!label) return null
      const fields = (d.fields ?? []).filter((f) => f.label?.trim()).map((f) => ({
        id: f.id || f.key, type: f.type, label: f.label.trim(), required: !!f.required, placeholder: f.placeholder?.trim() || undefined,
        options: hasOptions(f.type) ? (f.options ?? []).map((o) => o.trim()).filter(Boolean) : undefined,
      }))
      return { ...base, label, style: d.style, title: d.title?.trim() || label, description: d.description?.trim() ?? '', success: d.success?.trim() || FORM_SUCCESS, contact: d.contact, fields, url: null, t: null }
    }
    case 'heading': return d.text?.trim() ? { ...base, text: d.text.trim(), size: d.size, align: d.align } : null
    case 'grid': {
      const items = (d.items ?? []).filter((i) => i.label?.trim()).map((i) => ({ label: i.label.trim(), url: safeLink(i.url), icon: i.icon }))
      return items.length ? { ...base, columns: d.columns, items } : null
    }
    case 'image': return imgOf(d.image) ? { ...base, image: imgOf(d.image), alt: d.alt?.trim() ?? '', url: safeLink(d.url) } : null
    case 'gallery': {
      const items = (d.items ?? []).filter(imgOf).map((i) => ({ ...imgOf(i), alt: i.alt ?? '' }))
      return items.length ? { ...base, items } : null
    }
    case 'social': {
      const items = (d.items ?? []).filter((i) => String(i.value ?? '').trim()).map((i) => ({ network: i.network, url: null }))
      return items.length ? { ...base, items } : null
    }
    case 'product': {
      const items = (d.items ?? []).filter((i) => i.name?.trim()).map((i) => ({
        name: i.name.trim(), price: /^\d+$/.test(String(i.price ?? '').trim()) ? Number(i.price) : null, note: i.note?.trim() ?? '', image: imgOf(i.image), order_url: null,
      }))
      return items.length ? { ...base, button: d.button?.trim() || PRODUCT_BUTTON, items } : null
    }
    case 'map': {
      const address = String(d.address ?? '').trim().replace(/\s+/g, ' ')
      return address.length >= 5 ? { ...base, address, label: d.label?.trim() ?? '', ...mapUrls(address) } : null
    }
    case 'faq': {
      const items = (d.items ?? []).filter((i) => i.q?.trim() && i.a?.trim()).map((i) => ({ q: i.q.trim(), a: i.a.trim() }))
      return items.length ? { ...base, items } : null
    }
    case 'testimonial': {
      const items = (d.items ?? []).filter((i) => i.name?.trim() && i.quote?.trim()).map((i) => ({ name: i.name.trim(), role: i.role?.trim() ?? '', quote: i.quote.trim() }))
      return items.length ? { ...base, items } : null
    }
    case 'pricing': {
      const items = (d.items ?? []).filter((i) => i.name?.trim()).map((i) => ({
        name: i.name.trim(), price: /^\d+$/.test(String(i.price ?? '').trim()) ? Number(i.price) : null, unit: i.unit?.trim() ?? '', note: i.note?.trim() ?? '',
      }))
      return items.length ? { ...base, items } : null
    }
    case 'hours': {
      const days = (d.days ?? []).map((x) => ({ closed: !!x.closed, open: x.open, close: x.close }))
      return days.length === 7 && days.some((x) => !x.closed) ? { ...base, days, note: d.note?.trim() ?? '' } : null
    }
    case 'countdown': {
      const target = countdownTarget(d.target)
      return target ? { ...base, label: d.label?.trim() ?? '', ended: d.ended?.trim() || COUNTDOWN_ENDED, target } : null
    }
    default: return null
  }
}

const stripImage = (i) => (i?.path ? { path: i.path, w: i.w, h: i.h, ...(i.v?.length ? { v: i.v } : {}) } : null)

/** Blok yang dikirim ke PUT /api/profiles/{id}/pages/{page} (tanpa kunci lokal & URL gambar; pilihan kosong dibuang). */
export function blockPayload(b) {
  let data = b.data
  if (b.type === 'form') {
    data = { ...b.data, fields: b.data.fields.map(({ id, type, label, required, options, placeholder }) => ({ id: id || undefined, type, label, required, options: hasOptions(type) ? options.filter((o) => o.trim()) : undefined, placeholder })) }
  } else if (b.type === 'gallery') {
    data = { ...b.data, items: b.data.items.map((it) => ({ ...stripImage(it), alt: it.alt ?? '' })) }
  } else if (Array.isArray(b.data?.items)) {
    data = { ...b.data, items: b.data.items.map(({ key: _k, ...it }) => ('image' in it ? { ...it, image: stripImage(it.image) } : it)) }
  } else if (b.type === 'image') {
    data = { ...b.data, image: stripImage(b.data.image) }
  }
  return { id: b.id || undefined, type: b.type, is_visible: b.is_visible, show_from: b.show_from || null, show_until: b.show_until || null, data }
}
