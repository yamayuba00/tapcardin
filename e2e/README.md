# Tes end-to-end (Playwright)

Menguji alur kritis di browser sungguhan terhadap aplikasi yang **sudah berjalan** (lokal atau staging): kartu publik + beacon tap,
masuk, pencarian cepat Ctrl+K, jendela Unduh laporan (batas 2 bulan), **scan offline → antrean → terkirim**, dan audit aksesibilitas
otomatis (axe, WCAG 2 A/AA; pelanggaran *serious/critical* menggagalkan tes). Dijalankan di desktop (1280) dan ponsel (390).

```bash
# Edge yang sudah terpasang (tanpa unduh browser)
PW_CHANNEL=msedge E2E_CARD=<token kartu aktif> E2E_OTHER_CARD=<token kartu aktif orang lain> npx playwright test
# Mesin tanpa Edge / CI
npx playwright install chromium && E2E_CARD=… E2E_OTHER_CARD=… npx playwright test
npx playwright test --project=mobile e2e/a11y.spec.js   # satu berkas, satu ukuran layar
npx playwright show-report e2e-report                   # laporan HTML (jejak & tangkapan layar saat gagal)
```
| Variabel | Arti | Bawaan |
| --- | --- | --- |
| `E2E_APP` / `E2E_TAP` / `E2E_MAIN` | host workspace / kartu publik / landing | `http://app.localhost:8000` · `tap.localhost:8000` · `localhost:8000` |
| `E2E_CARD` | token kartu aktif (profil punya tombol Simpan kontak) | — (tes terkait dilewati) |
| `E2E_OTHER_CARD` | token kartu aktif milik **orang lain** (untuk tes scan) | — (dilewati) |
| `E2E_USER` | nama akun dummy di halaman login | `Rina Saputra` |
| `PW_CHANNEL` | `msedge` / `chrome` | Chromium bawaan Playwright |

Syarat lokal: `APP_ENV=local` + `DEV_LOGIN_CODE` (tombol akun dummy di halaman login), `php artisan db:seed`, worker antrean tidak wajib.
Tes **menulis data** (scan menyimpan koneksi dari `E2E_OTHER_CARD`; tap tercatat) — jangan arahkan ke produksi.
CI menjalankannya di job `e2e` (`.github/workflows/ci.yml`): server `php artisan serve` + database seed + `scripts/e2e-tokens.php`. Job ini belum masuk `ci-ok`; tambahkan ke `needs` setelah terbukti stabil.
