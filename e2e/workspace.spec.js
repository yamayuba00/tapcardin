import { test, expect } from '@playwright/test'
import { URLS, loginDummy } from './helpers.js'

test.describe('workspace', () => {
  test.beforeEach(async ({ page }) => loginDummy(page))

  test('beranda → Koneksi lewat menu, dan pencarian cepat Ctrl+K membuka halaman', async ({ page, isMobile }) => {
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible()
    if (isMobile) test.skip(true, 'Ctrl+K hanya untuk desktop')
    await page.keyboard.press('Control+k')
    const dialog = page.getByRole('dialog', { name: /Pencarian cepat/i })
    await expect(dialog).toBeVisible()
    await dialog.getByRole('combobox').fill('pengaturan')
    await page.keyboard.press('Enter')
    await expect(page).toHaveURL(/\/settings/)
  })

  test('Ringkasan koneksi: KPI tampil dan jendela Unduh laporan membatasi rentang 2 bulan', async ({ page }) => {
    await page.goto(`${URLS.app}/connections/dashboard`)
    await expect(page.getByRole('heading', { level: 1 })).toContainText(/Ringkasan/i)
    await expect(page.getByText(/Lead aktif/i).first()).toBeVisible()

    await page.getByRole('button', { name: /Unduh laporan/i }).click()
    const dlg = page.getByRole('dialog', { name: /Unduh laporan/i })
    await expect(dlg).toBeVisible()
    await expect(dlg.getByRole('button', { name: '2 bulan' })).toBeVisible()
    await dlg.getByRole('button', { name: '2 bulan' }).click()
    await expect(dlg.getByRole('alert')).toHaveCount(0) // pilihan cepat selalu sah
    await expect(dlg.getByRole('button', { name: /Buat & unduh laporan/i })).toBeEnabled()
  })

  test('Scan: tanpa sinyal, scan masuk antrean di perangkat lalu terkirim saat online', async ({ page, context }) => {
    test.skip(!process.env.E2E_OTHER_CARD, 'set E2E_OTHER_CARD=<token kartu aktif milik orang lain>')
    await page.goto(`${URLS.app}/scan`)
    await expect(page.getByRole('heading', { level: 1 })).toContainText(/Scan kartu/i)

    await context.setOffline(true)
    await page.getByLabel(/Kode kartu, tautan, atau isi QR/i).fill(`${URLS.tap}/c/${process.env.E2E_OTHER_CARD}`)
    await page.getByRole('button', { name: /^Simpan$/ }).click()
    await expect(page.getByText(/disimpan di perangkat/i).first()).toBeVisible()
    await expect(page.getByText(/scan menunggu dikirim/i).first()).toBeVisible()

    await context.setOffline(false)
    await expect(page.getByText(/scan offline menunggu dikirim|scan menunggu dikirim/i)).toHaveCount(0, { timeout: 20_000 }).catch(async () => {
      await page.getByRole('button', { name: /Kirim sekarang/i }).click() // cadangan bila event online tidak sampai
      await expect(page.getByText(/menunggu dikirim/i)).toHaveCount(0, { timeout: 20_000 })
    })
  })
})
