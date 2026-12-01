// Transport PC/SC untuk thread utama: meneruskan perintah ke worker (pcsc-worker.js) dan menyimpan status reader/kartu
// dari event-nya. Antarmukanya sama dengan createPcscTransport (status, transmit, waitForCard, close, event reader/card).
import { EventEmitter } from 'node:events'
import { Worker } from 'node:worker_threads'
import { TagError } from './tag.js'

export function createWorkerTransport({ readerFilter = '', log = () => {}, createWorker = () => new Worker(new URL('./pcsc-worker.js', import.meta.url), { workerData: { readerFilter } }) } = {}) {
  const em = new EventEmitter()
  const pending = new Map()
  let reader = null
  let card = false
  let seq = 0
  let dead = null

  const fail = (message) => {
    dead = message
    for (const p of pending.values()) p.reject(new TagError('no_reader', message))
    pending.clear()
  }

  const worker = createWorker()
  worker.on('message', (m) => {
    switch (m.type) {
      case 'log': log(m.text); break
      case 'ready': log('modul PC/SC dimuat'); break
      case 'fatal': log(m.message); fail(m.message); break
      case 'reader':
        reader = m.name ?? null
        if (!reader) card = false
        em.emit('reader', reader)
        break
      case 'card':
        card = !!m.present
        em.emit('card', { present: card, uid: m.uid ?? null })
        break
      case 'reply': {
        const p = pending.get(m.id)
        if (!p) break
        pending.delete(m.id)
        if (m.ok) p.resolve(Buffer.from(m.data))
        else p.reject(m.name === 'TagError' ? new TagError(m.code, m.message) : new Error(m.message))
        break
      }
    }
  })
  worker.on('error', (e) => { log(`galat modul PC/SC: ${e.message}`); fail('Modul PC/SC berhenti. Jalankan ulang konektor.') })
  worker.on('exit', (code) => { if (code !== 0) fail('Modul PC/SC berhenti. Jalankan ulang konektor.') })

  return Object.assign(em, {
    status: () => ({ reader, card }),
    transmit: (apdu) => new Promise((resolve, reject) => {
      if (dead) return reject(new TagError('no_reader', dead))
      const id = ++seq
      pending.set(id, { resolve, reject })
      worker.postMessage({ type: 'transmit', id, apdu })
    }),
    waitForCard(ms) {
      if (card) return Promise.resolve()
      return new Promise((resolve, reject) => {
        const onCard = (c) => { if (c.present) { cleanup(); resolve() } }
        const t = setTimeout(() => { cleanup(); reject(new TagError('no_card', 'Tidak ada kartu terdeteksi. Letakkan kartu di atas reader lalu tekan Tulis lagi.')) }, ms)
        const cleanup = () => { clearTimeout(t); em.off('card', onCard) }
        em.on('card', onCard)
      })
    },
    close: () => { worker.postMessage({ type: 'close' }); return worker.terminate?.() },
  })
}
