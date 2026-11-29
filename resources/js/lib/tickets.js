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
