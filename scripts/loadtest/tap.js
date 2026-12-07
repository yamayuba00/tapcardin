// Uji beban jalur tap TapCard (k6). Meniru HP yang menempel/memindai kartu: GET /c/{token} (+ beacon /hit bila server memakai
// mode cache), sesekali unduh vCard. Model terbuka (arrival-rate): laju kedatangan tap dijaga tetap walau server melambat,
// jadi hasilnya jujur tentang kapasitas — bukan "VU menunggu".
//
//   k6 run -e BASE=https://tap.staging.contoh.id -e SCENARIO=load -e RATE=100 scripts/loadtest/tap.js
//
// JANGAN dijalankan ke produksi tanpa izin: tiap tap ikut tercatat (analitik, notifikasi, antrean). Pakai staging/tenant uji.
// Variabel: lihat scripts/loadtest/README.md
import http from 'k6/http'
import { check, fail, sleep } from 'k6'
import { Counter, Rate, Trend } from 'k6/metrics'
import { SharedArray } from 'k6/data'

const BASE = (__ENV.BASE || 'http://tap.localhost:8000').replace(/\/$/, '')
const HOST = __ENV.HOST || '' // paksa header Host bila BASE = IP/origin langsung
const SCENARIO = __ENV.SCENARIO || 'smoke' // smoke | load | spike | soak | stress
const RATE = Number(__ENV.RATE || 50) // tap per detik pada puncak
const SPOOF_IP = __ENV.SPOOF_IP === '1' // kirim IP acak (X-Forwarded-For / CF-Connecting-IP) — hanya untuk staging yang mempercayai proxy
const ASSETS = __ENV.ASSETS === '1' // ikut mengunduh JS/CSS /build seperti browser asli
const VCARD_SHARE = Number(__ENV.VCARD_SHARE || 0.08)
const SOAK_MIN = Number(__ENV.SOAK_MIN || 30)

const tokens = new SharedArray('tokens', () => {
  if (__ENV.TOKENS) return __ENV.TOKENS.split(',').map((t) => t.trim()).filter(Boolean)
  return JSON.parse(open(__ENV.TOKENS_FILE || './tokens.json'))
})

// Hanya status ini yang dianggap sukses; 429 (rate limit) dan 5xx dihitung gagal agar terlihat.
http.setResponseCallback(http.expectedStatuses(200, 204))

const shellMs = new Trend('tap_shell_ms', true)
const beaconMs = new Trend('tap_beacon_ms', true)
const rateLimited = new Counter('tap_rate_limited')
const beacons = new Counter('tap_beacons')
const cacheHit = new Counter('tap_cache_hit')
const cacheMiss = new Counter('tap_cache_miss')
const shellOk = new Rate('tap_shell_ok')

const UAS = [
  'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
  'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Mobile Safari/537.36',
  'Mozilla/5.0 (Linux; Android 13; Redmi Note 12) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Mobile Safari/537.36',
  'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36',
]
const SRC = ['nfc', 'nfc', 'nfc', 'nfc', 'nfc', 'nfc', 'nfc', 'qr', 'qr', 'link'] // ±70% NFC, 20% QR, 10% tautan

const pick = (arr) => arr[Math.floor(Math.random() * arr.length)]
const ip = () => `${10 + Math.floor(Math.random() * 200)}.${Math.floor(Math.random() * 255)}.${Math.floor(Math.random() * 255)}.${1 + Math.floor(Math.random() * 253)}`

/** Tahap laju (tap/detik) per skenario. */
function stages() {
  const r = Math.max(1, RATE)
  switch (SCENARIO) {
    case 'load': return [{ target: r, duration: '2m' }, { target: r, duration: '5m' }, { target: 0, duration: '30s' }]
    case 'spike': return [{ target: Math.max(1, Math.round(r / 5)), duration: '1m' }, { target: r * 4, duration: '30s' }, { target: r * 4, duration: '2m' },
      { target: Math.max(1, Math.round(r / 5)), duration: '30s' }, { target: Math.max(1, Math.round(r / 5)), duration: '1m' }]
    case 'soak': return [{ target: r, duration: '2m' }, { target: r, duration: `${SOAK_MIN}m` }, { target: 0, duration: '1m' }]
    case 'stress': return Array.from({ length: 8 }, (_, i) => ({ target: Math.round((r * (i + 2)) / 2), duration: '2m' })).concat([{ target: 0, duration: '1m' }])
    default: return null
  }
}

const st = stages()
export const options = {
  scenarios: {
    taps: st
      ? { executor: 'ramping-arrival-rate', startRate: 1, timeUnit: '1s', stages: st, preAllocatedVUs: Math.max(50, RATE * 2), maxVUs: Math.max(200, RATE * 12) }
      : { executor: 'shared-iterations', vus: 2, iterations: 10, maxDuration: '1m' },
  },
  thresholds: {
    'http_req_failed{name:shell}': ['rate<0.01'], // < 1% gagal (termasuk 429 & 5xx)
    'http_req_duration{name:shell}': ['p(95)<800', 'p(99)<2000'],
    'http_req_duration{name:beacon}': ['p(95)<400'],
    tap_shell_ok: ['rate>0.99'],
    tap_rate_limited: ['count<=' + Math.max(5, Math.round(RATE * 3))],
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  discardResponseBodies: false,
}

export function setup() {
  if (!tokens.length) fail('Tidak ada token kartu. Buat dengan: php scripts/loadtest/make-tokens.php 200 > scripts/loadtest/tokens.json')
  // Rate limit jaringan: 1200 tap/menit per (IP + token) = 20/detik per token dari SATU alamat IP. Satu mesin k6 = satu IP.
  const need = Math.ceil((RATE * (SCENARIO === 'spike' ? 4 : SCENARIO === 'stress' ? 5 : 1)) / 15)
  if (!SPOOF_IP && tokens.length < need) {
    console.warn(`PERINGATAN: ${tokens.length} token untuk puncak ±${need * 15} tap/dtk. Rate limit per IP+token (20/dtk) akan memberi 429 `
      + `dan menyamarkan kapasitas asli. Tambah token (≥ ${need}), jalankan dari beberapa IP, atau pakai SPOOF_IP=1 di staging.`)
  }
  const probe = http.get(`${BASE}/c/${tokens[0]}`, { headers: hdrs('Mozilla/5.0 (probe) Mobile Safari/604.1'), tags: { name: 'probe' } })
  if (probe.status !== 200) fail(`Probe gagal: GET ${BASE}/c/${tokens[0]} → HTTP ${probe.status}. Periksa BASE/HOST dan token.`)
  const mode = probe.body && probe.body.includes('"beacon":true') ? 'cache (beacon)' : 'server (tap dicatat di shell)'
  console.log(`Target ${BASE} · mode kartu: ${mode} · skenario ${SCENARIO} · puncak ${RATE} tap/dtk · ${tokens.length} token`)
  return { mode }
}

function hdrs(ua) {
  const h = { 'User-Agent': ua, Accept: 'text/html,application/xhtml+xml', 'Accept-Language': 'id-ID,id;q=0.9' }
  if (HOST) h.Host = HOST
  if (SPOOF_IP) {
    const a = ip()
    h['X-Forwarded-For'] = a
    h['CF-Connecting-IP'] = a
  }
  return h
}

const assetCache = {}
function loadAssets(html) {
  if (!ASSETS) return
  const urls = assetCache.urls ?? (assetCache.urls = [...html.matchAll(/(?:src|href)="([^"]*\/build\/assets\/[^"]+\.(?:js|css))"/g)].map((m) => m[1]))
  if (urls.length) http.batch(urls.map((u) => ['GET', u.startsWith('http') ? u : `${BASE}${u}`, null, { tags: { name: 'asset' }, headers: HOST ? { Host: HOST } : {} }]))
}

// satu iterasi = satu orang menempelkan/memindai kartu
export default function () {
  const token = pick(tokens)
  const src = pick(SRC)
  // UA unik per tap → tiap iterasi dianggap pengunjung baru (dedup & rate limit per perangkat tidak menutupi beban)
  const ua = `${pick(UAS)} TCLT/${__VU}-${__ITER}`
  const headers = hdrs(ua)

  const res = http.get(`${BASE}/c/${token}?src=${src}`, { headers, tags: { name: 'shell' } })
  shellMs.add(res.timings.duration)
  const ok = check(res, {
    'shell 200': (r) => r.status === 200,
    'shell berisi data kartu': (r) => typeof r.body === 'string' && r.body.includes('data-config'),
  })
  shellOk.add(ok)
  if (res.status === 429) rateLimited.add(1)
  const xc = res.headers['X-Card-Cache'] || res.headers['Cf-Cache-Status'] || ''
  if (/HIT/i.test(xc)) cacheHit.add(1)
  else if (xc) cacheMiss.add(1)
  if (!ok) return

  loadAssets(res.body)

  // Mode cache: HTML tidak mencatat tap; browser memanggil beacon (sama seperti CardResolver.vue)
  if (res.body.includes('"beacon":true')) {
    const b = http.post(`${BASE}/api/c/${token}/hit?src=${src}`, null, { headers, tags: { name: 'beacon' } })
    beaconMs.add(b.timings.duration)
    beacons.add(1)
    check(b, { 'beacon 204': (r) => r.status === 204 })
  }

  if (Math.random() < VCARD_SHARE) {
    const v = http.get(`${BASE}/c/${token}/vcard`, { headers, tags: { name: 'vcard' } })
    check(v, { 'vcard 200/204': (r) => r.status === 200 || r.status === 204 })
  }
  if (!st) sleep(0.3 + Math.random()) // smoke: jeda kecil agar terbaca
}

const ms = (m, k) => (m && m.values && m.values[k] !== undefined ? `${m.values[k].toFixed(0)} ms` : '—')

export function handleSummary(data) {
  const m = data.metrics
  const reqs = m.http_reqs ? m.http_reqs.values.rate : 0
  const failed = m['http_req_failed{name:shell}'] ? m['http_req_failed{name:shell}'].values.rate : 0
  const hits = m.tap_cache_hit ? m.tap_cache_hit.values.count : 0
  const miss = m.tap_cache_miss ? m.tap_cache_miss.values.count : 0
  const failedThresholds = Object.entries(m).flatMap(([name, x]) => Object.entries(x.thresholds || {}).filter(([, t]) => !t.ok).map(([rule]) => `${name}: ${rule}`))
  const lines = [
    '',
    `=== Uji beban tap · skenario ${SCENARIO} · puncak ${RATE} tap/dtk · ${BASE} ===`,
    `Permintaan total : ${m.http_reqs ? m.http_reqs.values.count : 0} (${reqs.toFixed(1)}/dtk, semua jenis)`,
    `Halaman kartu    : p50 ${ms(m.tap_shell_ms, 'med')} · p95 ${ms(m.tap_shell_ms, 'p(95)')} · p99 ${ms(m.tap_shell_ms, 'p(99)')} · maks ${ms(m.tap_shell_ms, 'max')}`,
    `Beacon /hit      : ${m.tap_beacons ? m.tap_beacons.values.count : 0} terkirim · p95 ${ms(m.tap_beacon_ms, 'p(95)')}`,
    `Gagal (halaman)  : ${(failed * 100).toFixed(2)}% · 429 rate limit: ${m.tap_rate_limited ? m.tap_rate_limited.values.count : 0}`,
    `Cache edge       : ${hits + miss ? `${Math.round((hits / (hits + miss)) * 100)}% HIT (${hits}/${hits + miss})` : 'tidak terbaca (tidak ada header X-Card-Cache / cf-cache-status)'}`,
    failedThresholds.length ? `HASIL: GAGAL — ${failedThresholds.join('; ')}` : 'HASIL: LULUS semua ambang batas',
    '',
  ]
  return { stdout: lines.join('\n'), 'loadtest-summary.json': JSON.stringify(data, null, 2) }
}
