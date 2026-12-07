import { expect } from '@playwright/test'

export const URLS = {
  main: process.env.E2E_MAIN || 'http://localhost:8000',
  app: process.env.E2E_APP || 'http://app.localhost:8000',
  tap: process.env.E2E_TAP || 'http://tap.localhost:8000',
}
/** Token kartu milik akun dummy (E2E_CARD) dan kartu orang lain (E2E_OTHER_CARD) — lihat e2e/README.md. */
export const CARD = process.env.E2E_CARD
export const OTHER_CARD = process.env.E2E_OTHER_CARD
export const USER = process.env.E2E_USER || 'Rina Saputra'

/** Masuk lewat tombol akun dummy di halaman login (hanya lokal). */
export async function loginDummy(page, name = USER) {
  await page.goto(`${URLS.app}/login`)
  await page.getByRole('button', { name: new RegExp(name, 'i') }).first().click()
  await expect(page).toHaveURL(/\/dashboard|\/$/, { timeout: 20_000 })
}
