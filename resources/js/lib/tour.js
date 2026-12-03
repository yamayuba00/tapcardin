// Definisi tur produk (murni, tanpa DOM/Driver.js agar mudah diuji). Elemen target ditandai data-tour="<key>" di layout;
// langkah yang elemennya tidak tampil (menu tersembunyi karena izin, atau sidebar di ponsel) otomatis dilewati.
export const selector = (key) => `[data-tour="${key}"]`

const DASHBOARD = [
  { key: 'welcome', title: 'Selamat datang di TapCard', text: (c) => `Halo${c.firstName ? ` ${c.firstName}` : ''}! Tur singkat ini menunjukkan tempat-tempat penting. Hanya sekitar 1 menit dan bisa dilewati kapan saja.` },
  { key: 'nav-cards', title: 'Kartu saya', text: () => 'Di sini kartu digital dan bio link Anda. Atur isi profil dan bagikan lewat NFC atau QR.' },
  { key: 'nav-connections', title: 'Daftar koneksi', text: () => 'Setiap orang yang menukar kontak atau mengisi formulir masuk ke sini, lengkap dengan pengingat Follow-up.' },
  { key: 'nav-analytics', title: 'Analitik', text: () => 'Lihat berapa kali kartu di-tap dan tautan diklik.' },
  {
    key: 'nav-designs', title: 'Desain & merchandise',
    text: (c) => (c.orderingOpen ? 'Rancang kartu fisik di Design Studio lalu pesan cetak.' : 'Rancang kartu di Design Studio. Pemesanan kartu fisik sedang ditutup sementara; kartu digital online tetap bisa dipakai.'),
  },
  { key: 'nav-billing', title: 'Paket & tagihan', text: () => 'Lihat paket aktif dan fitur yang bisa dibuka.' },
  { key: 'bell', title: 'Notifikasi', text: () => 'Kabar tap baru, pembayaran, dan balasan tim muncul di sini.' },
  { key: 'nav-menu', title: 'Menu lainnya', text: () => 'Analitik, Desain, Pesanan, Paket & tagihan, Bantuan, dan pengaturan ada di tombol Menu ini.' },
  { key: 'nav-help', title: 'Bantuan', text: () => 'Butuh bantuan? FAQ dan tiket ada di sini. Tur ini bisa diulang dari halaman Bantuan.' },
]

export const TOURS = { dashboard: DASHBOARD }

/** Semua kunci elemen yang mungkin dipakai tur (untuk memeriksa mana yang tampil). */
export const tourKeys = (name) => (TOURS[name] ?? []).filter((s) => s.key !== 'welcome').map((s) => s.key)

/**
 * @param {string} name nama tur
 * @param {{name?: string, orderingOpen?: boolean, present: Set<string>}} ctx `present` = kunci yang elemennya terlihat di layar
 * @returns {{key: string, element: string|null, title: string, description: string}[]}
 */
export function buildSteps(name, ctx) {
  const c = { firstName: (ctx.name ?? '').trim().split(/\s+/)[0] ?? '', orderingOpen: ctx.orderingOpen !== false }
  return (TOURS[name] ?? [])
    .filter((s) => s.key === 'welcome' || ctx.present.has(s.key))
    .map((s) => ({ key: s.key, element: s.key === 'welcome' ? null : selector(s.key), title: s.title, description: s.text(c) }))
}
