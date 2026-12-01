import { EventEmitter } from 'node:events'
import test from 'node:test'
import assert from 'node:assert/strict'
import { createWorkerTransport } from '../src/pcsc-proxy.js'
import { TagError } from '../src/tag.js'

function fakeWorker() {
  const w = new EventEmitter()
  w.sent = []
  w.postMessage = (m) => w.sent.push(m)
  w.terminate = () => Promise.resolve(0)
  return w
}

test('event reader & kartu dari worker menjadi status dan event transport', () => {
  const w = fakeWorker()
  const t = createWorkerTransport({ createWorker: () => w })
  const seen = []
  t.on('reader', (n) => seen.push(['reader', n]))
  t.on('card', (c) => seen.push(['card', c.present, c.uid]))

  assert.deepEqual(t.status(), { reader: null, card: false })
  w.emit('message', { type: 'reader', name: 'ACS ACR122U PICC' })
  w.emit('message', { type: 'card', present: true, uid: '04AABB' })
  assert.deepEqual(t.status(), { reader: 'ACS ACR122U PICC', card: true })
  w.emit('message', { type: 'reader', name: null })
  assert.deepEqual(t.status(), { reader: null, card: false })
  assert.deepEqual(seen, [['reader', 'ACS ACR122U PICC'], ['card', true, '04AABB'], ['reader', null]])
})

test('transmit dikirim ke worker dan dijawab sebagai Buffer; TagError dipulihkan', async () => {
  const w = fakeWorker()
  const t = createWorkerTransport({ createWorker: () => w })

  const ok = t.transmit(Buffer.from([0xff, 0xca]))
  assert.deepEqual(w.sent[0], { type: 'transmit', id: 1, apdu: Buffer.from([0xff, 0xca]) })
  w.emit('message', { type: 'reply', id: 1, ok: true, data: new Uint8Array([0x04, 0x90, 0x00]) })
  assert.deepEqual(await ok, Buffer.from([0x04, 0x90, 0x00]))

  const bad = t.transmit(Buffer.from([0x00]))
  w.emit('message', { type: 'reply', id: 2, ok: false, name: 'TagError', code: 'no_card', message: 'Tidak ada kartu di reader.' })
  await assert.rejects(bad, (e) => e instanceof TagError && e.code === 'no_card')
})

test('waitForCard selesai saat kartu datang dan gagal saat waktu habis', async () => {
  const w = fakeWorker()
  const t = createWorkerTransport({ createWorker: () => w })
  const wait = t.waitForCard(1000)
  w.emit('message', { type: 'card', present: true, uid: null })
  await wait
  await t.waitForCard(10) // kartu masih ada → langsung selesai

  w.emit('message', { type: 'card', present: false })
  await assert.rejects(t.waitForCard(20), (e) => e.code === 'no_card')
})

test('worker mati → perintah tertunda dan berikutnya ditolak dengan pesan jelas', async () => {
  const w = fakeWorker()
  const t = createWorkerTransport({ createWorker: () => w })
  const inflight = t.transmit(Buffer.from([1]))
  w.emit('exit', 1)
  await assert.rejects(inflight, /Modul PC\/SC berhenti/)
  await assert.rejects(t.transmit(Buffer.from([2])), /Modul PC\/SC berhenti/)
})
