// Berjalan di worker thread: memegang modul native PC/SC. Panggilan native bisa menggantung tanpa batas (mis. layanan
// Smart Card Windows mati dan belum ada reader), jadi tidak boleh berada di thread yang melayani WebSocket.
import { parentPort, workerData } from 'node:worker_threads'
import { createPcscTransport } from './pcsc.js'

const post = (m) => parentPort.postMessage(m)
const log = (text) => post({ type: 'log', text })

try {
  const t = createPcscTransport({ readerFilter: workerData?.readerFilter ?? '', log })
  t.on('reader', (name) => post({ type: 'reader', name }))
  t.on('card', (c) => post({ type: 'card', ...c }))
  post({ type: 'ready' })

  parentPort.on('message', async (m) => {
    if (m.type === 'close') { t.close?.(); return }
    if (m.type !== 'transmit') return
    try {
      const res = await t.transmit(Buffer.from(m.apdu))
      post({ type: 'reply', id: m.id, ok: true, data: res })
    } catch (e) {
      post({ type: 'reply', id: m.id, ok: false, code: e?.code ?? null, name: e?.name ?? 'Error', message: e?.message ?? String(e) })
    }
  })
} catch (e) {
  post({ type: 'fatal', message: e.message })
}
