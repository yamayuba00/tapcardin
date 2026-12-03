// Scan kartu tanpa sinyal: hasil scan masuk antrean di perangkat (IndexedDB), dikirim otomatis saat online kembali.
import { computed, ref } from 'vue'
import { ApiError } from '@/api/client'
import { scansApi } from '@/api/workspace'
import { createQueue, idbAdapter, memoryAdapter } from '@/lib/offlineQueue'
import { useToastStore } from '@/stores/toast'

let adapter
try { adapter = typeof indexedDB !== 'undefined' ? idbAdapter() : memoryAdapter() } catch { adapter = memoryAdapter() }
const queue = createQueue(adapter)
const pending = ref(0)
const syncing = ref(false)
const online = ref(typeof navigator === 'undefined' ? true : navigator.onLine)
let started = false

const refresh = () => queue.count().then((n) => (pending.value = n)).catch(() => {})
/** Gagal jaringan / server sibuk → coba lagi nanti. Ditolak validasi (4xx lain) → dibuang dengan pesan. */
export const isRetryable = (e) => !(e instanceof ApiError) || e.status >= 500 || e.status === 429 || e.status === 419 || e.status === 401

/** Teks hasil scan yang tampak seperti kartu TapCard (URL /c/{token}, token polos, atau kode pendek) — tidak butuh nama. */
export const looksTapcard = (v) => /\/c\/[0-9A-Za-z]{10}(?:[/?#]|$)/.test(v) || /^[0-9A-Za-z]{10}$/.test(v.trim()) || /^tc[·.\- ]/i.test(v.trim())

export function useOfflineScans() {
  const toast = useToastStore()

  async function enqueue(payload) {
    await queue.add(payload)
    await refresh()
  }

  async function sync({ quiet = false } = {}) {
    if (syncing.value || !navigator.onLine) return null
    syncing.value = true
    try {
      const r = await queue.flush((item) => scansApi.save({ ...item.payload, client_id: item.id }), isRetryable)
      if (!quiet || r.sent.length || r.rejected.length) {
        if (r.sent.length) toast.ok(`${r.sent.length} scan offline terkirim.`)
        for (const x of r.rejected) toast.error(`Scan offline ditolak: ${x.error.message}`)
      }
      return r
    } finally {
      syncing.value = false
      await refresh()
    }
  }

  return { pending, syncing, online: computed(() => online.value), enqueue, sync, refresh }
}

/** Dipanggil sekali dari layout workspace: kirim antrean saat aplikasi dibuka & setiap kali sinyal kembali. */
export function initOfflineSync() {
  if (started || typeof window === 'undefined') return
  started = true
  const { sync, refresh: count } = useOfflineScans()
  window.addEventListener('online', () => { online.value = true; sync() })
  window.addEventListener('offline', () => { online.value = false })
  count().then(() => sync({ quiet: true }))
  // muat halaman Scan di latar agar tersimpan di cache service worker → bisa dibuka saat offline
  const warm = () => import('@/pages/workspace/Scan/index.vue').catch(() => {})
  'requestIdleCallback' in window ? window.requestIdleCallback(warm, { timeout: 8000 }) : setTimeout(warm, 4000)
}
