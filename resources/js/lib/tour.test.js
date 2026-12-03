import test from 'node:test'
import assert from 'node:assert/strict'
import { buildSteps, selector, tourKeys } from './tour.js'

const all = new Set(tourKeys('dashboard'))

test('tur dashboard desktop: semua langkah kecuali tombol Menu ponsel', () => {
  const present = new Set([...all].filter((k) => k !== 'nav-menu'))
  const steps = buildSteps('dashboard', { name: 'Bayu Priyambada', present })
  assert.deepEqual(steps.map((s) => s.key), ['welcome', 'nav-cards', 'nav-connections', 'nav-analytics', 'nav-designs', 'nav-billing', 'bell', 'nav-help'])
  assert.equal(steps[0].element, null, 'sambutan di tengah layar tanpa elemen')
  assert.equal(steps[1].element, selector('nav-cards'))
  assert.match(steps[0].description, /Halo Bayu!/, 'nama depan saja')
})

test('tur ponsel: hanya elemen yang tampil + langkah Menu, sisanya dilewati', () => {
  const steps = buildSteps('dashboard', { name: 'Rina', present: new Set(['nav-cards', 'nav-connections', 'bell', 'nav-menu']) })
  assert.deepEqual(steps.map((s) => s.key), ['welcome', 'nav-cards', 'nav-connections', 'bell', 'nav-menu'])
})

test('menu tersembunyi (izin/paket) tidak membuat tur gagal; hanya sambutan bila tak ada elemen', () => {
  assert.deepEqual(buildSteps('dashboard', { present: new Set() }).map((s) => s.key), ['welcome'])
  assert.match(buildSteps('dashboard', { present: new Set() })[0].description, /^Halo!/, 'tanpa nama tetap sopan')
})

test('teks Desain berganti saat pemesanan kartu fisik ditutup', () => {
  const present = new Set(['nav-designs'])
  const open = buildSteps('dashboard', { present, orderingOpen: true }).find((s) => s.key === 'nav-designs')
  const closed = buildSteps('dashboard', { present, orderingOpen: false }).find((s) => s.key === 'nav-designs')
  assert.match(open.description, /pesan cetak/)
  assert.match(closed.description, /ditutup sementara/)
  assert.match(closed.description, /kartu digital online tetap bisa dipakai/)
})

test('tur tak dikenal menghasilkan daftar kosong', () => {
  assert.deepEqual(buildSteps('tidak-ada', { present: all }), [])
  assert.deepEqual(tourKeys('tidak-ada'), [])
})
