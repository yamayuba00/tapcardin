// Panel staf: halaman Katalog (5 halaman), Batch jual langsung, dan Jual kartu tidak error dan tidak meluber di ponsel.
// Akun dummy hanya lokal (APP_ENV=local): admin@tapcard.test / password123.
import { expect, test } from '@playwright/test'

const PANEL = process.env.E2E_PANEL || 'http://panel.localhost:8000'
const PAGES = [
  ['/catalog/kartu', 'Chip & kartu fisik'],
  ['/catalog/pengiriman', 'Pengiriman & ongkir'],
  ['/catalog/lanyard', 'Lanyard'],
  ['/catalog/addon', 'Add-on'],
  ['/catalog/kontak', 'Jenis kontak bio link'],
  ['/batches', 'Batch kartu'],
]

test.beforeEach(async ({ page }) => {
  await page.goto(`${PANEL}/login`)
  await page.getByLabel('Email').fill('admin@tapcard.test')
  await page.getByLabel('Password', { exact: true }).fill(process.env.E2E_PANEL_PASSWORD || 'password123')
  await page.getByRole('button', { name: /masuk/i }).first().click()
  await expect(page).not.toHaveURL(/login/, { timeout: 20_000 })
})

for (const [path, title] of PAGES) {
  test(`panel ${path} tampil tanpa error dan tanpa geser horizontal`, async ({ page }, info) => {
    const errors = []
    page.on('pageerror', (e) => errors.push(e.message))
    page.on('console', (m) => m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text()) && errors.push(m.text()))
    await page.goto(`${PANEL}${path}`)
    await expect(page.getByRole('heading', { name: title, level: 1 }).first()).toBeVisible({ timeout: 20_000 })
    await page.waitForLoadState('networkidle')
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
    expect(overflow, 'halaman tidak boleh menggeser ke samping').toBeLessThanOrEqual(1)
    if (process.env.E2E_SHOTS) await page.screenshot({ path: `${process.env.E2E_SHOTS}/${info.project.name}-${path.replaceAll('/', '_')}.png`, fullPage: true })
    expect(errors).toEqual([])
  })
}

test('master chip tampil di Katalog dan dipakai form batch jual langsung', async ({ page }) => {
  await page.goto(`${PANEL}/catalog/kartu`)
  await expect(page.getByLabel('Modal NTAG215')).toBeVisible({ timeout: 20_000 })
  await expect(page.getByLabel('Harga jual langsung NTAG215')).toBeVisible()

  await page.goto(`${PANEL}/batches`)
  await expect(page.getByText(/modal chip/i).first()).toBeVisible({ timeout: 20_000 })
  await expect(page.getByText(/harga jual langsung/i).first()).toBeVisible()
})

test('isian jumlah tidak bisa minus (mentok di 1)', async ({ page }) => {
  await page.goto(`${PANEL}/batches`)
  const qty = page.getByLabel('Jumlah kartu')
  await qty.fill('')
  await qty.press('-')
  await qty.type('5')
  await expect(qty).toHaveValue('5')
  await qty.fill('-9')
  await qty.blur()
  await expect(qty).toHaveValue('1')
})
