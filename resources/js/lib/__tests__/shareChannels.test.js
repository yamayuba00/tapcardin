import { test } from 'node:test'
import assert from 'node:assert/strict'
import { shareChannels } from '../shareChannels.js'

test('tautan & teks di-encode, semua saluran punya href aman', () => {
  const list = shareChannels({ url: 'https://tap.id/c/ABC?x=1&y=2', text: 'Halo & selamat <b>pagi</b>', title: 'Budi' })
  assert.deepEqual(list.map((c) => c.key), ['whatsapp', 'telegram', 'sms', 'email', 'linkedin', 'x', 'facebook'])
  for (const c of list) {
    assert.match(c.href, /^(https:\/\/|sms:|mailto:)/)
    assert.ok(!c.href.includes('<b>'), `${c.key}: teks tidak ter-encode`)
  }
  assert.ok(list[0].href.includes(encodeURIComponent('Halo & selamat')))
  assert.ok(list[4].href.endsWith(encodeURIComponent('https://tap.id/c/ABC?x=1&y=2')))
})
