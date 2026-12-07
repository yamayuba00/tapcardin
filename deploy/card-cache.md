# Cache halaman kartu publik (traffic tinggi)

Tiap tap NFC/QR membuka `https://tap.domain/c/{token}`. Tanpa cache, setiap kunjungan menjalankan PHP + beberapa query. Mode cache
memisahkan **menyajikan halaman** (boleh di-cache) dari **mencatat tap** (beacon dari browser), sehingga lonjakan tap tidak lagi
membebani PHP & database per kunjungan.

## Cara kerja
| | Tanpa cache (bawaan, `CARD_CACHE_TTL=0`) | Mode cache (`CARD_CACHE_TTL=60`) |
| --- | --- | --- |
| `GET /c/{token}` profil aktif | PHP, mencatat tap, `private, no-store` | HTML publik `s-maxage=60`; **tidak mencatat** |
| Pencatatan tap | di server saat GET | browser memanggil `POST /api/c/{token}/hit?src=…&utm_…` (sendBeacon) |
| Kartu hilang / nonaktif / pixel / tak dikenal | dicatat server | **tetap** `private, no-store` dan dicatat server (peringatan "kartu hilang di-tap" tidak bergantung beacon) |
| Bot & pratinjau tautan (WhatsApp) | tidak dihitung | tidak menjalankan JS → tidak mengirim beacon → tidak dihitung |
| Perubahan profil terlihat | langsung | paling lama TTL (60 dtk) |

Dedup per pengunjung (`tap_dedupe_minutes`), rate limit `tap`, dan analitik (sumber, UTM, kota, perangkat) memakai logika yang sama.
Halaman publik ini tanpa sesi/cookie, jadi aman di-cache. (Nonce CSP ikut tersalin selama TTL; halaman ini tidak punya skrip inline
kecuali pixel, dan halaman ber-pixel memang tidak pernah di-cache.)

## Mengaktifkan (urutan)
1. Pasang cache di salah satu (atau keduanya):
   - **Nginx**: `deploy/nginx/card-cache.conf` (micro-cache, kunci host+path tanpa query).
   - **Cloudflare**: Cache Rule → ekspresi `(http.host starts_with "tap." and http.request.uri.path matches "^/c/[0-9A-Za-z]{10}$")` →
     *Eligible for cache*, **Edge TTL: Use cache-control header if present**, **Cache key: Ignore query string**, bypass bila ada cookie.
     Domain bio sendiri (Pro+) bisa ditambahkan ke ekspresi yang sama.
2. Di `.env`: `CARD_CACHE_TTL=60` (opsional `CARD_CACHE_SWR=30`), lalu `php artisan config:cache` dan reload PHP-FPM.
3. Periksa: `curl -sI https://tap.domain/c/TOKEN` dua kali → header `X-Card-Cache: HIT` (Nginx) / `cf-cache-status: HIT` (Cloudflare);
   tap tetap bertambah di dashboard (lewat beacon). Kartu hilang harus selalu `no-store`.
4. Mundur kapan saja: `CARD_CACHE_TTL=0` → perilaku lama, cache yang sudah tersimpan kedaluwarsa dalam ≤ TTL.

## Catatan
- Pemakai tanpa JavaScript tidak tercatat tap-nya (di mode ini). Chip NFC membuka browser HP biasa, jadi praktis semuanya menjalankan JS.
- Jangan menaikkan TTL > 300 dtk: pemilik yang mengedit profil menunggu selama TTL, dan kartu yang baru dijeda/hilang tetap
  tampil sampai cache kedaluwarsa (kartu hilang/dijeda sudah `no-store` begitu server melihat statusnya; jeda ≤ TTL untuk salinan lama).
