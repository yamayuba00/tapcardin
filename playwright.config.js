// Tes end-to-end (Playwright) untuk alur kritis. Berjalan terhadap aplikasi yang SUDAH hidup (lokal / staging):
//   PW_CHANNEL=msedge npx playwright test            (memakai Edge yang terpasang — tanpa unduh browser)
//   npx playwright install chromium && npx playwright test   (CI / mesin tanpa Edge)
// Host: E2E_APP (workspace), E2E_TAP (kartu publik), E2E_MAIN (landing). Akun dummy butuh APP_ENV=local + DEV_LOGIN_CODE.
import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './e2e',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false,
  workers: 1, // satu pengguna dummy bersama: urutan penting, hindari balapan data
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'e2e-report' }]],
  use: {
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...(process.env.PW_CHANNEL ? { channel: process.env.PW_CHANNEL } : {}),
  },
  projects: [
    { name: 'desktop', use: { viewport: { width: 1280, height: 800 } } },
    { name: 'mobile', use: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
  ],
})
