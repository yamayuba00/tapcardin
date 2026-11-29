import { test } from 'node:test'
import assert from 'node:assert/strict'
import { blockPayload, editableData, embedOf, newBlock, newField, parseVideo, presentBlock, scheduleState, wibTime } from '../bioBlocks.js'

test('parseVideo mengenali penyedia yang sama dengan server', () => {
  const cases = {
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10': ['youtube', 'dQw4w9WgXcQ', 'video'],
    'https://m.youtube.com/shorts/dQw4w9WgXcQ': ['youtube', 'dQw4w9WgXcQ', 'short'],
    'https://youtu.be/dQw4w9WgXcQ?si=x': ['youtube', 'dQw4w9WgXcQ', 'video'],
    'https://vimeo.com/76979871': ['vimeo', '76979871', 'video'],
    'https://www.tiktok.com/@rina/video/7234567890123456789': ['tiktok', '7234567890123456789', 'video'],
    'https://open.spotify.com/intl-id/track/4uLU6hMCjMI75M1A2tKUQC': ['spotify', '4uLU6hMCjMI75M1A2tKUQC', 'track'],
  }
  for (const [url, [provider, id, kind]] of Object.entries(cases)) assert.deepEqual(parseVideo(url), { provider, id, kind }, url)
  for (const bad of ['https://youtube.com/watch?v=short', 'javascript:alert(1)', 'https://evil.com/youtube.com/watch?v=dQw4w9WgXcQ', 'ftp://vimeo.com/76979871', '', null]) {
    assert.equal(parseVideo(bad), null, String(bad))
  }
})

test('embedOf memberi ukuran per penyedia', () => {
  assert.equal(embedOf({ provider: 'youtube', id: 'x', kind: 'short' }).ratio, '9/16')
  assert.equal(embedOf({ provider: 'spotify', id: 'x', kind: 'playlist' }).height, 352)
  assert.equal(embedOf({ provider: 'spotify', id: 'x', kind: 'track' }).height, 152)
})

test('presentBlock menyembunyikan blok yang belum lengkap', () => {
  assert.equal(presentBlock(newBlock('button')), null)
  assert.equal(presentBlock(newBlock('video')), null)
  const b = newBlock('button')
  b.data.label = ' Ajak Kolaborasi '
  assert.equal(presentBlock(b).label, 'Ajak Kolaborasi')
  const v = newBlock('video')
  v.data.url = 'https://youtu.be/dQw4w9WgXcQ'
  assert.equal(presentBlock(v).embed_url, 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
})

test('blok simpan kontak memakai teks bawaan bila kosong', () => {
  const b = newBlock('save_contact')
  assert.equal(presentBlock(b).label, 'Simpan ke Kontak HP')
  b.data.label = '  '
  assert.equal(presentBlock(b).label, 'Simpan ke Kontak HP')
  b.data.label = 'Simpan nomor saya'
  assert.equal(presentBlock(b).label, 'Simpan nomor saya')
})

test('newBlock tidak berbagi objek data antar blok', () => {
  const a = newBlock('button')
  const b = newBlock('button')
  a.data.label = 'x'
  assert.equal(b.data.label, '')
  assert.notEqual(a.key, b.key)
})

test('blockPayload membuang kunci lokal', () => {
  const t = { ...newBlock('text'), id: '01ABC' }
  assert.deepEqual(blockPayload(t), { id: '01ABC', type: 'text', is_visible: true, show_from: null, show_until: null, data: { title: '', body: '', align: 'left' } })
  assert.equal(blockPayload(newBlock('text')).id, undefined)
})

test('jadwal tampil blok: status dihitung dalam WIB, sama dengan server', () => {
  const at = Date.parse('2026-12-10T17:00:00+07:00')
  assert.equal(scheduleState({ show_from: '', show_until: '' }, at), null)
  assert.equal(scheduleState({ show_from: '2026-12-12T09:00', show_until: '' }, at), 'upcoming')
  assert.equal(scheduleState({ show_from: '2026-12-10T16:00', show_until: '2026-12-10T18:00' }, at), 'live')
  assert.equal(scheduleState({ show_from: '', show_until: '2026-12-10T17:00' }, at), 'ended', 'batas akhir eksklusif')
  assert.equal(wibTime('2026-13-40T99:00'), null)
  assert.deepEqual(blockPayload({ ...newBlock('divider'), show_from: '2026-12-12T09:00' }).show_from, '2026-12-12T09:00')
})

test('formulir: pratinjau memakai judul bawaan, pertanyaan kosong & pilihan kosong dibuang', () => {
  const f = newBlock('form')
  assert.equal(presentBlock(f), null, 'tanpa teks tombol belum tampil')
  f.data.label = 'Ajak Kolaborasi'
  const q = newField('select')
  q.label = 'Jenis'
  q.options = ['Endorse', ' ', 'Review']
  f.data.fields = [q, newField('text')]
  const p = presentBlock(f)
  assert.equal(p.title, 'Ajak Kolaborasi')
  assert.equal(p.success, 'Terima kasih! Pesan Anda sudah terkirim.')
  assert.deepEqual(p.fields.map((x) => x.label), ['Jenis'])
  assert.deepEqual(p.fields[0].options, ['Endorse', 'Review'])
  const payload = blockPayload(f).data.fields
  assert.deepEqual(payload[0].options, ['Endorse', 'Review'])
  assert.equal(payload[1].options, undefined)
  assert.equal(payload[0].id, undefined, 'ID baru diberi server')
})

test('editableData melengkapi pertanyaan formulir dari server', () => {
  const d = editableData('form', { label: 'X', fields: [{ id: 'abc123', type: 'text', label: 'Nama brand', required: true }] })
  assert.deepEqual(d.fields[0], { key: 'abc123', placeholder: '', id: 'abc123', type: 'text', label: 'Nama brand', required: true, options: [] })
  assert.equal(d.success, '')
  const payload = blockPayload({ id: 'B1', type: 'form', is_visible: true, data: d }).data.fields[0]
  assert.equal(payload.id, 'abc123', 'ID lama dipertahankan agar jawaban tetap terpetakan')
})

test('safeLink hanya http/https/mailto/tel (sama dengan BioBlocks::link)', async () => {
  const { safeLink } = await import('../bioBlocks.js')
  assert.equal(safeLink('contoh.com/a'), 'https://contoh.com/a')
  assert.equal(safeLink('tel:+62812000111'), 'tel:+62812000111')
  for (const bad of ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,<b>', 'vbscript:x', 'https://user@evil.com', 'localhost', '']) assert.equal(safeLink(bad), null, bad)
})

test('blok baru: preview, peta, hitung mundur, dan payload tanpa kunci lokal', async () => {
  const { countdownTarget, countdownParts, mapUrls, rupiah, templateBlocks, SECTION_TEMPLATES } = await import('../bioBlocks.js')
  assert.equal(countdownTarget('2027-01-15T19:30'), '2027-01-15T19:30:00+07:00')
  for (const bad of ['2027-02-30T10:00', '2027-01-01', 'besok', '<script>']) assert.equal(countdownTarget(bad), null, bad)
  assert.deepEqual(countdownParts('2027-01-02T00:00:00+07:00', Date.parse('2027-01-01T00:00:00+07:00') - 61000), { days: 1, hours: 0, minutes: 1, seconds: 1, ended: false })
  assert.equal(countdownParts('2020-01-01T00:00:00+07:00').ended, true)
  assert.equal(mapUrls('Jl. A "x" & B').embed_url, 'https://www.google.com/maps?q=Jl.%20A%20%22x%22%20%26%20B&output=embed')
  assert.equal(rupiah(150000), 'Rp150.000')

  const g = newBlock('grid')
  assert.equal(presentBlock(g), null)
  g.data.items[0] = { ...g.data.items[0], label: 'Katalog', url: 'javascript:alert(1)' }
  assert.equal(presentBlock(g).items[0].url, null, 'tautan berbahaya tidak dipakai di preview')
  const p = blockPayload(g)
  assert.equal('key' in p.data.items[0], false)

  const gal = newBlock('gallery')
  gal.data.items = [{ key: 'k', path: '2026/12/x.webp', w: 10, h: 5, url: 'https://cdn/x.webp', alt: 'A' }]
  assert.deepEqual(blockPayload(gal).data.items, [{ path: '2026/12/x.webp', w: 10, h: 5, alt: 'A' }])
  assert.equal(presentBlock(gal).items[0].url, 'https://cdn/x.webp')

  for (const tpl of SECTION_TEMPLATES) {
    const blocks = templateBlocks(tpl)
    assert.ok(blocks.length >= 3, tpl.key)
    assert.equal(new Set(blocks.map((b) => b.key)).size, blocks.length)
  }
})
