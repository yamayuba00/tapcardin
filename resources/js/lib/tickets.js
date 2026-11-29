// Label & warna status/prioritas tiket dukungan — dipakai app (pengguna) dan panel (staf).
export const STATUS = {
  open: { label: 'Menunggu', tone: 'warn' },
  in_progress: { label: 'Diproses', tone: 'info' },
  closed: { label: 'Selesai', tone: 'ok' },
}

export const PRIORITY = {
  low: { label: 'Rendah', tone: 'muted' },
  medium: { label: 'Sedang', tone: 'info' },
  high: { label: 'Mendesak', tone: 'danger' },
}

export const CATEGORY = {
  card: 'Kartu & NFC',
  order: 'Pesanan & pengiriman',
  billing: 'Paket & tagihan',
  account: 'Akun & login',
  bio: 'Bio link & domain',
  other: 'Lainnya',
}
export const CATEGORY_OPTIONS = Object.entries(CATEGORY).map(([value, label]) => ({ value, label }))

export const STATUS_FILTERS = [
  { value: '', label: 'Semua' },
  { value: 'open', label: 'Menunggu' },
  { value: 'in_progress', label: 'Diproses' },
  { value: 'closed', label: 'Selesai' },
]

export const PRIORITY_OPTIONS = [
  { value: 'low', label: 'Rendah' },
  { value: 'medium', label: 'Sedang' },
  { value: 'high', label: 'Mendesak' },
]

export const EVENT_LABELS = {
  created: () => 'Tiket dibuat',
  closed: (e) => ({ user: 'Ditutup oleh pengguna', staff: 'Ditutup oleh tim', auto: 'Ditutup otomatis (tidak ada balasan)' })[e.data?.by] ?? 'Tiket ditutup',
  reopened: () => 'Dibuka kembali',
  status: (e) => `Status: ${STATUS[e.data?.from]?.label ?? '—'} → ${STATUS[e.data?.to]?.label ?? '—'}`,
  priority: (e) => `Prioritas: ${PRIORITY[e.data?.from]?.label ?? '—'} → ${PRIORITY[e.data?.to]?.label ?? '—'}`,
  assigned: (e) => (e.data?.to ? `Ditugaskan ke ${e.data.to}` : 'Penugasan dilepas'),
  rated: (e) => `Dinilai ${e.data?.rating}/5`,
}

export const MAX_FILE_BYTES = 1024 * 1024
export const MAX_FILES = 3
export const FILE_ACCEPT = '.jpg,.jpeg,.png,.webp,.pdf'

export const fileSize = (n) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)

/** Objek → FormData (lampiran sebagai `attachments[]`, null/kosong dilewati, boolean → 1/0). */
export function toForm(obj) {
  const fd = new FormData()
  for (const [k, v] of Object.entries(obj)) {
    if (v === null || v === undefined || v === '') continue
    if (Array.isArray(v)) v.forEach((f) => fd.append(`${k}[]`, f))
    else fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v)
  }
  return fd
}

/** Sisa waktu target respons: "2 jam lagi" / "terlambat 3 jam". */
export function dueLabel(iso, now = new Date()) {
  const m = Math.round((new Date(iso).getTime() - now.getTime()) / 60000)
  const abs = Math.abs(m)
  const t = abs < 60 ? `${abs} menit` : abs < 1440 ? `${Math.floor(abs / 60)} jam` : `${Math.floor(abs / 1440)} hari`
  return m < 0 ? `terlambat ${t}` : `${t} lagi`
}
