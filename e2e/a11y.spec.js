import AxeBuilder from '@axe-core/playwright'
import { test, expect } from '@playwright/test'
import { CARD, URLS, loginDummy } from './helpers.js'

/** Audit aksesibilitas otomatis (WCAG 2 A/AA). Yang dihitung hanya pelanggaran serious/critical; sisanya dilaporkan di konsol. */
async function audit(page, name) {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze()
  const bad = r.violations.filter((v) => ['serious', 'critical'].includes(v.impact))
  for (const v of r.violations) console.log(`[a11y ${name}] ${v.impact} ${v.id}: ${v.nodes.length} elemen — ${v.help}`)
  expect(bad.map((v) => `${v.id} (${v.nodes.length}): ${v.nodes[0].target.join(' ')}`), `${name}: pelanggaran serius`).toEqual([])
}

test.describe('aksesibilitas', () => {
  test('landing', async ({ page }) => {
    await page.goto(URLS.main)
    await page.waitForLoadState('networkidle')
    await audit(page, 'landing')
  })
  test('login', async ({ page }) => {
    await page.goto(`${URLS.app}/login`)
    await audit(page, 'login')
  })
  test('kartu publik', async ({ page }) => {
    test.skip(!CARD, 'set E2E_CARD')
    await page.goto(`${URLS.tap}/c/${CARD}`)
    await page.waitForLoadState('networkidle')
    await audit(page, 'kartu-publik')
  })
  test('workspace: beranda, ringkasan koneksi, scan, kartu', async ({ page }) => {
    await loginDummy(page)
    for (const [path, name] of [['/dashboard', 'beranda'], ['/connections/dashboard', 'ringkasan-koneksi'], ['/scan', 'scan'], ['/cards', 'kartu']]) {
      await page.goto(`${URLS.app}${path}`)
      await page.waitForLoadState('networkidle')
      await audit(page, name)
    }
  })
  test('komponen baru: pencarian cepat, jendela unduh + pemilih tanggal', async ({ page, isMobile }) => {
    await loginDummy(page)
    await page.goto(`${URLS.app}/connections/dashboard`)
    await page.waitForLoadState('networkidle')
    await page.getByRole('button', { name: /Unduh laporan/i }).click()
    await expect(page.getByRole('dialog')).toBeVisible()
    await audit(page, 'jendela-unduh')
    await page.keyboard.press('Escape')
    if (!isMobile) {
      await page.keyboard.press('Control+k')
      await expect(page.getByRole('dialog', { name: /Pencarian cepat/i })).toBeVisible()
      await audit(page, 'pencarian-cepat')
    }
  })
})
