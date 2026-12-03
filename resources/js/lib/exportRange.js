// Aturan rentang tanggal ekspor dashboard lead — sama dengan LeadDashboardController::export (server tetap memvalidasi).
// Maks. 2 bulan kalender dari tanggal mulai, tidak di masa depan, tidak lebih dari 24 bulan ke belakang.

export const EXPORT_MAX_MONTHS = 2
export const EXPORT_LOOKBACK_MONTHS = 24

const pad = (n) => String(n).padStart(2, '0')
export const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const parse = (s) => (/^\d{4}-\d{2}-\d{2}$/.test(s ?? '') ? new Date(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) : null)

/** Tambah bulan kalender; hari yang tak ada di bulan tujuan dipangkas ke akhir bulan (31 Des + 2 bln = 28/29 Feb), seperti Carbon::addMonths tanpa overflow. */
export function addMonths(d, n) {
  const t = new Date(d.getFullYear(), d.getMonth() + n, 1)
  t.setDate(Math.min(d.getDate(), new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate()))
  return t
}

const plusDay = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + 1)

/** Pesan galat untuk rentang (YYYY-MM-DD), atau '' bila sah. `today` bisa disuntik untuk tes. */
export function rangeError(from, to, today = new Date()) {
  const f = parse(from)
  const t = parse(to)
  if (!f || !t) return 'Pilih tanggal mulai dan tanggal akhir.'
  if (t < f) return 'Tanggal akhir tidak boleh sebelum tanggal mulai.'
  const day = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  if (t > day) return 'Tanggal akhir tidak boleh di masa depan.'
  if (f < addMonths(day, -EXPORT_LOOKBACK_MONTHS)) return `Data lebih dari ${EXPORT_LOOKBACK_MONTHS} bulan ke belakang tidak tersedia.`
  if (t >= addMonths(f, EXPORT_MAX_MONTHS)) return `Rentang maksimal ${EXPORT_MAX_MONTHS} bulan. Pilih rentang yang lebih pendek.`
  return ''
}

/** Pilihan cepat (selalu sah): 7 / 30 hari & 2 bulan terakhir, bulan ini, bulan lalu. */
export function presets(today = new Date()) {
  const day = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  const back = (n) => new Date(day.getFullYear(), day.getMonth(), day.getDate() - n)
  const first = new Date(day.getFullYear(), day.getMonth(), 1)
  const prevFirst = new Date(day.getFullYear(), day.getMonth() - 1, 1)
  const prevLast = new Date(day.getFullYear(), day.getMonth(), 0)
  return [
    { label: '7 hari', from: ymd(back(6)), to: ymd(day) },
    { label: '30 hari', from: ymd(back(29)), to: ymd(day) },
    { label: '2 bulan', from: ymd(plusDay(addMonths(day, -EXPORT_MAX_MONTHS))), to: ymd(day) },
    { label: 'Bulan ini', from: ymd(first), to: ymd(day) },
    { label: 'Bulan lalu', from: ymd(prevFirst), to: ymd(prevLast) },
  ]
}

export const bytesLabel = (n) => (n == null ? '' : n < 1024 ? `${n} B` : n < 1048576 ? `${Math.round(n / 1024)} KB` : `${(n / 1048576).toFixed(1)} MB`)
