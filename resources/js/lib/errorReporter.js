// Melaporkan error JavaScript di browser ke server (dikelompokkan di panel → Error aplikasi). Hanya di produksi,
// maksimal 5 laporan per kunjungan, tanpa data pribadi (server membuang query dan ID dari path).
import { apiKeyHeader } from '@/api/client'

const IGNORE = /ResizeObserver loop|^Script error\.?$|Non-Error promise rejection|Failed to fetch|Load failed|NetworkError|AbortError|The operation was aborted|chrome-extension:|moz-extension:/i
const seen = new Set()
let sent = 0

const cookie = (name) => {
  const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return m ? decodeURIComponent(m[1]) : null
}

export function reportError(err) {
  try {
    if (!import.meta.env.PROD || err?.name === 'ApiError') return // ApiError = galat bisnis yang sudah ditampilkan ke pengguna
    const message = String(err?.message ?? err ?? '').slice(0, 1000)
    if (!message || IGNORE.test(message)) return
    const stack = typeof err?.stack === 'string' ? err.stack.slice(0, 6000) : null
    const key = `${message}|${stack?.split('\n')[1] ?? ''}|${location.pathname}`
    if (seen.has(key) || sent >= 5) return
    seen.add(key)
    sent++
    const xsrf = cookie('XSRF-TOKEN')
    fetch('/api/client-errors', {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}), ...apiKeyHeader() },
      body: JSON.stringify({ message, stack, path: location.pathname }),
    }).catch(() => {})
  } catch { /* melapor tidak boleh menimbulkan error baru */ }
}

export function installErrorReporter(app) {
  const previous = app.config.errorHandler
  app.config.errorHandler = (err, instance, info) => {
    if (previous) previous(err, instance, info)
    else console.error(err)
    reportError(err)
  }
  window.addEventListener('error', (e) => reportError(e.error ?? e.message))
  window.addEventListener('unhandledrejection', (e) => reportError(e.reason))
}
