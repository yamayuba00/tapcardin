import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createQueue, memoryAdapter } from '../offlineQueue.js'

const net = (e) => e.message === 'net'

test('flush mengirim berurutan dan mengosongkan antrean', async () => {
  const q = createQueue(memoryAdapter())
  await q.add({ v: 1 }); await q.add({ v: 2 })
  const seen = []
  const r = await q.flush(async (i) => { seen.push(i.payload.v); return 'ok' }, net)
  assert.deepEqual(seen, [1, 2])
  assert.equal(r.sent.length, 2)
  assert.equal(r.left, 0)
})

test('gagal jaringan menghentikan flush dan butir tetap tersimpan; ditolak server dibuang', async () => {
  const q = createQueue(memoryAdapter())
  await q.add({ v: 'a' }); await q.add({ v: 'b' }); await q.add({ v: 'c' })
  let n = 0
  const r1 = await q.flush(async (i) => {
    n++
    if (i.payload.v === 'a') throw new Error('ditolak')
    throw new Error('net')
  }, net)
  assert.equal(n, 2, 'berhenti di kegagalan jaringan')
  assert.equal(r1.rejected.length, 1)
  assert.equal(r1.left, 2)
  const r2 = await q.flush(async () => 'ok', net)
  assert.equal(r2.left, 0)
})

test('flush bersamaan berbagi satu proses (tidak mengirim dua kali)', async () => {
  const q = createQueue(memoryAdapter())
  await q.add({ v: 1 })
  let calls = 0
  const send = async () => { calls++; await new Promise((r) => setTimeout(r, 5)) }
  await Promise.all([q.flush(send, net), q.flush(send, net)])
  assert.equal(calls, 1)
})
