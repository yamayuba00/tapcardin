import { test } from 'node:test'
import assert from 'node:assert/strict'
import { addMonths, presets, rangeError, ymd } from '../exportRange.js'

const today = new Date(2026, 11, 3) // 3 Des 2026

test('rentang kurang dari 2 bulan sah, tepat 2 bulan ditolak', () => {
  assert.equal(rangeError('2026-10-04', '2026-12-03', today), '') // 2 bulan - 1 hari
  assert.match(rangeError('2026-10-03', '2026-12-03', today), /maksimal 2 bulan/)
  assert.equal(rangeError('2026-12-01', '2026-12-03', today), '')
})

test('tepi akhir bulan: 31 Des + 2 bulan = 28 Feb', () => {
  assert.equal(ymd(addMonths(new Date(2026, 11, 31), 2)), '2027-02-28')
  assert.equal(ymd(addMonths(new Date(2027, 11, 31), 2)), '2028-02-29') // kabisat
  assert.equal(rangeError('2026-01-01', '2026-02-28', new Date(2026, 5, 1)), '')
  assert.match(rangeError('2026-01-01', '2026-03-01', new Date(2026, 5, 1)), /maksimal/)
})

test('terbalik, masa depan, terlalu lama, dan kosong ditolak', () => {
  assert.match(rangeError('2026-12-03', '2026-12-01', today), /sebelum/)
  assert.match(rangeError('2026-12-03', '2026-12-04', today), /masa depan/)
  assert.match(rangeError('2020-01-01', '2020-01-31', today), /24 bulan/)
  assert.match(rangeError('', '2026-12-01', today), /Pilih tanggal/)
  assert.match(rangeError('besok', 'lusa', today), /Pilih tanggal/)
})

test('semua pilihan cepat sah', () => {
  for (const p of presets(today)) assert.equal(rangeError(p.from, p.to, today), '', p.label)
  for (const t of [new Date(2026, 0, 31), new Date(2026, 2, 31), new Date(2028, 2, 1)]) {
    for (const p of presets(t)) assert.equal(rangeError(p.from, p.to, t), '', `${p.label} @ ${ymd(t)}`)
  }
})
