import { test, expect } from '@playwright/test'
import { CARD, URLS } from './helpers.js'

test.describe('kartu publik /c/{token}', () => {
  test.skip(!CARD, 'set E2E_CARD=<token kartu aktif>')

  test('profil tampil, ada tombol simpan kontak, dan tap hanya dicatat sekali (server ATAU beacon)', async ({ page }) => {
    const hits = []
    page.on('request', (r) => r.method() === 'POST' && r.url().includes(`/api/c/${CARD}/hit`) && hits.push(r.url()))

    const res = await page.goto(`${URLS.tap}/c/${CARD}?src=qr&utm_source=e2e`)
    expect(res.status()).toBe(200)
    await expect(page.getByText(/Simpan ke Kontak HP/i).first()).toBeVisible()
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()

    // mode cache (beacon: true) → tepat satu beacon dengan sumber & UTM; mode biasa → tanpa beacon (server sudah mencatat)
    await page.waitForTimeout(1500)
    const cfg = JSON.parse((await page.locator('#app').getAttribute('data-config')) ?? '{}')
    const beacon = cfg.initial?.card?.beacon === true
    if (beacon) {
      expect(hits).toHaveLength(1)
      expect(hits[0]).toContain('src=qr')
      expect(hits[0]).toContain('utm_source=e2e')
    } else {
      expect(hits).toHaveLength(0)
    }
  })

  test('token tidak dikenal menampilkan halaman netral (bukan galat mentah)', async ({ page }) => {
    const res = await page.goto(`${URLS.tap}/c/ZZZZZZZZZZ`)
    expect(res.status()).toBe(404)
    await expect(page.locator('body')).not.toContainText('Exception')
  })
})
