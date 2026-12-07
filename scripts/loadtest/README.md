# Uji beban tap (k6)

Mengukur berapa tap per detik yang sanggup dilayani — jalur `GET /c/{token}` (kartu di-tap / QR dipindai), beacon `POST /api/c/{token}/hit`
(bila mode cache aktif), dan sesekali unduh vCard. Model terbuka: laju tap dijaga tetap, jadi lonjakan nyata terlihat sebagai latensi/galat.

> **Hanya untuk staging atau lokal.** Setiap tap uji ikut tercatat (tabel `taps`, analitik, notifikasi pemegang, antrean `taps`).
> Jangan menembak produksi tanpa izin dan tanpa tenant uji.

## Persiapan
1. Pasang k6: `winget install k6` (Windows), `brew install k6`, atau Docker: `docker run --rm -i grafana/k6 run - < scripts/loadtest/tap.js`.
2. Ambil token kartu aktif dari database staging (menolak jalan di APP_ENV=production):
   ```bash
   php scripts/loadtest/make-tokens.php 200 > scripts/loadtest/tokens.json   # 200 kartu acak
   ```
   Atau beri langsung: `-e TOKENS=Ab3dE5gH7j,Zk9...`
3. Pastikan staging punya data realistis (profil dengan bio/blok, bukan kartu kosong) dan worker antrean berjalan (`taps`, `notify`).

## Menjalankan
```bash
# 1) smoke: 10 iterasi, pastikan skrip & target benar
k6 run -e BASE=https://tap.staging.contoh.id scripts/loadtest/tap.js

# 2) beban normal: naik ke 100 tap/dtk, tahan 5 menit
k6 run -e BASE=https://tap.staging.contoh.id -e SCENARIO=load -e RATE=100 scripts/loadtest/tap.js

# 3) lonjakan (acara besar): 20 → 400 tap/dtk mendadak, tahan 2 menit, turun
k6 run -e BASE=... -e SCENARIO=spike -e RATE=100 scripts/loadtest/tap.js

# 4) soak: 30 menit pada laju tetap (cari kebocoran memori / antrean menumpuk)
k6 run -e BASE=... -e SCENARIO=soak -e RATE=100 -e SOAK_MIN=30 scripts/loadtest/tap.js

# 5) stress: naik bertahap sampai ±5× RATE — cari titik patah
k6 run -e BASE=... -e SCENARIO=stress -e RATE=100 scripts/loadtest/tap.js
```
Hasil: ringkasan di terminal + `loadtest-summary.json` (lengkap). Gunakan `-e ASSETS=1` untuk ikut mengunduh JS/CSS seperti browser asli
(mengukur Nginx/CDN statis), `-e VCARD_SHARE=0.2` untuk memperbanyak unduhan vCard.

| Variabel | Arti | Bawaan |
| --- | --- | --- |
| `BASE` | alamat host tap, mis. `https://tap.staging.contoh.id` | `http://tap.localhost:8000` |
| `HOST` | paksa header `Host` bila `BASE` berupa IP/origin langsung | — |
| `SCENARIO` | `smoke` `load` `spike` `soak` `stress` | `smoke` |
| `RATE` | tap per detik pada puncak | 50 |
| `TOKENS` / `TOKENS_FILE` | token dipisah koma / berkas JSON | `./tokens.json` |
| `SPOOF_IP` | `1` = kirim IP acak lewat `X-Forwarded-For` & `CF-Connecting-IP` (hanya bila server mempercayai proxy — staging) | 0 |
| `ASSETS` | `1` = unduh aset `/build` | 0 |

## Rate limit ikut menguji — baca ini sebelum menilai hasil
Server membatasi **20 tap/detik per (alamat IP + token)** dan 60/menit per (IP + browser + token). Satu mesin k6 = satu IP, jadi tanpa cukup token
Anda akan melihat **429**, bukan kapasitas asli. Skrip memperingatkan di awal bila token kurang (aturan: ≥ puncak ÷ 15 token). Pilihan:
banyak token (≥ 200 untuk 100 tap/dtk), beberapa mesin k6 dengan IP berbeda, atau `SPOOF_IP=1` di staging di belakang proxy tepercaya.
UA dibuat unik per tap (kunjungan dianggap pengunjung baru, dedup tidak menutupi beban) dan lolos filter bot.

## Cara membaca hasil
Ambang lulus (bisa diubah di `options.thresholds`): halaman kartu **p95 < 800 ms, p99 < 2 dtk**, gagal **< 1%**, beacon **p95 < 400 ms**, 429 hampir nol.

| Gejala | Biasanya berarti |
| --- | --- |
| p95 naik tajam, tanpa galat | PHP-FPM penuh antre (`max_children`), atau cache/DB lambat → pasang Redis, naikkan worker, aktifkan mode cache |
| Banyak 502/504 | FPM/Nginx kehabisan worker atau timeout → cek `pm.max_children`, log `php-fpm` |
| 429 banyak | rate limit per IP+token (lihat di atas), bukan server lambat |
| Galat 5xx saat spike lalu pulih | pool koneksi PostgreSQL habis → PgBouncer, naikkan `max_connections` |
| Latensi stabil tetapi **antrean `taps` menumpuk** | worker `tapcard-queue` kurang → tambah `numprocs`; cek "Umur job tertua" di Panel → Sistem |
| `Cache edge: 0% HIT` padahal `CARD_CACHE_TTL>0` | cache edge belum aktif / kunci cache salah → `deploy/card-cache.md` |

## Yang dipantau di server selama uji
- Panel → **Sistem**: "Umur job tertua", "Job menunggu", "Error server 15 menit", memori Redis.
- `htop` / `pm2`-setara: CPU, RAM, `php-fpm: pool` (jumlah proses aktif), koneksi PostgreSQL (`select count(*) from pg_stat_activity`).
- `php artisan tapcard:slow-queries` setelah uji (butuh `pg_stat_statements`).
- Nginx: `$upstream_response_time`, 5xx, dan (mode cache) `X-Card-Cache`.

## Membandingkan mode
Jalankan skenario yang sama dua kali: `CARD_CACHE_TTL=0` (tap dicatat di shell) lalu `CARD_CACHE_TTL=60` dengan cache Nginx/Cloudflare aktif
(`deploy/card-cache.md`). Selisih p95 dan beban PHP/DB itulah manfaat nyatanya; skrip mendeteksi mode otomatis dari data awal halaman.

## Membersihkan data uji (staging)
```sql
-- tap uji; `taps` dipartisi per bulan, filter waktu memakai indeks
delete from taps where created_at >= '2026-12-07 10:00+07';
```
Bersihkan juga notifikasi & rollup (`daily_card_stats`) bila perlu, atau cukup pulihkan snapshot database staging.
