# TapCard

**Kartu nama NFC & digital dengan bio link, tukar kontak, dan pengelolaan lead — dalam satu platform.**

Satu tap ke ponsel (atau scan QR) membuka profil pemilik kartu: orang yang Anda temui bisa menyimpan kontak dengan
satu ketukan dan berbagi kontaknya balik. Setiap pertemuan tercatat sebagai koneksi yang bisa ditindaklanjuti.
Isi kartu bisa diubah kapan saja tanpa cetak ulang, dan pengguna bisa langsung mulai dengan **kartu digital gratis**
sebelum kartu fisiknya tiba.

---

## Fitur

### Untuk pemilik kartu
- **Kartu fisik NFC + QR** — aktivasi sekali (oleh pembeli atau dengan kode 8 karakter di kemasan); jeda, laporkan
  hilang (tap berikutnya hanya melihat halaman netral & pemilik diberi tahu lokasinya), minta kartu pengganti.
- **Kartu digital** — dibuat otomatis saat daftar: desain sama seperti kartu fisik, QR asli di sisi belakang, bisa
  **diunduh sebagai gambar**, dibagikan lewat QR layar penuh, tautan pendek `tap…/@nama`, atau WhatsApp.
- **Bio link per kartu** — setiap kartu punya halaman sendiri: 8 tema, 15 warna aksen, tata letak & gaya tombol,
  45 jenis kontak (WhatsApp, sosial media, toko online, rekening bank, QRIS, e-wallet), **Simpan Kontak** (vCard).
  Halaman disusun dari **blok** (simpan kontak, tombol, teks, video YouTube/TikTok/Vimeo/Spotify, pemisah, kontak) dan
  satu kartu bisa punya **3 bio link** (mis. Kerja / Pameran / Personal) — hanya satu yang aktif saat kartu di-tap.
  Blok **Formulir**: pertanyaan dibuat pemilik (teks, pilihan, tanggal, angka, dll.); jawaban masuk ke Koneksi.
- **Tukar Kontak & koneksi** — lawan bicara mengirim kontaknya lewat formulir dengan persetujuan tercatat; koneksi
  punya tahap pipeline, catatan, tag, pengingat follow-up, impor/ekspor CSV, dan dashboard lead yang bisa diatur.
- **Event, Mode Event & Mode Reader** — bawa kartu ke event (tap, Tukar Kontak & formulir dari kartu itu otomatis tercatat ke event selama berlangsung) atau tandai lewat Mode Event; baca kartu orang lain lewat NFC, kamera QR, atau kode.
- **Analitik** — jumlah tap, pengunjung unik, simpan kontak, sumber (NFC / QR / tautan), kota, tautan terpopuler.
- **Notifikasi realtime** & aplikasi yang bisa **dipasang di layar utama** (PWA) dengan pintasan "Bagikan kartu".
- **Panduan awal** — checklist kelengkapan bio, @nama, berbagi kartu, dan kartu fisik di Beranda.

### Design Studio
- **Editor kartu** — mulai dari kartu kosong, 8 template, atau template sendiri; teks, bentuk, ikon, gambar & logo,
  pilih banyak, grup, ratakan, putar, kunci, lapisan, undo/redo, grid & snap, pratinjau cetak + unduh PNG.
- **Editor lanyard** — tali 15/20/25 mm × 90 cm, desain satu pola yang diulang, cetak 1 atau 2 sisi, pilihan pengait,
  harga langsung dari katalog, dan pratinjau kartu menggantung di tali.
- **Editor merchandise** — jaket, kaos/baju, tote bag, mug, dan topi: area cetak sesuai produk (depan/belakang),
  warna bahan, dan pratinjau siluet produk. Pemesanan cetak merchandise segera hadir.
- **Mode sederhana di editor** — pilih layout siap pakai (kartu: 9 layout; kaos/jaket: logo dada, logo tengah,
  punggung, nama & nomor; tote bag, mug, topi), isi teks & logo, pilih warna bahan/tulisan; edit bebas tetap tersedia.
- **Brand kit bersama** — warna, logo, nama merek, tagline dipakai kartu & lanyard sekaligus; elemen bisa disalin dua arah.
- **Cek siap cetak otomatis** — batas aman, area potong, ukuran teks & QR, area chip NFC dan lubang lanyard.
  QR, ikon NFC, dan logo TapCard selalu dibangun ulang server sehingga tidak bisa rusak.

### Pemesanan kartu fisik & lanyard
- **Keranjang**: kartu, ID badge, & lanyard satuan atau paket kartu + lanyard pasangan; pesan item yang dicentang.
- **Kode promo**, alamat kirim lengkap yang dicek per kolom, dan pembayaran **QRIS**.
- **Pesan dari desain sendiri** — pilih desain yang lolos cek cetak, jenis kartu (PVC NFC / NFC Secure) dan jumlah,
  lanyard (lebar, sisi cetak, pengait mengikuti desain), metode kirim & alamat; harga dihitung server dari katalog.
- **Bayar lewat payment service yang sama** dengan langganan (saat ini QRIS); status dikonfirmasi otomatis.
- **Langsung ke produksi** — panel → Pesanan → *Mulai produksi* membuat batch per item kartu yang tertaut ke pemesan;
  token, encode NFC, QC, lalu *Kirim* dengan resi. Kartu yang tiba bisa diaktifkan pemesan tanpa kode.
- **Desain dibekukan** saat dipesan, sehingga yang dicetak sama dengan yang dibayar; pelanggan memantau status & resi.

### Untuk bisnis
- **Workspace perusahaan** di subdomain sendiri atau **domain kustom** (verifikasi DNS), anggota, peran & izin.
- **Paket & langganan** — bulanan/tahunan, checkout lewat **payment service** (saat ini QRIS; gateway diganti cukup lewat env), voucher, invoice & kuitansi, pengingat
  perpanjangan, masa tenggang, dan turun ke paket gratis otomatis.
- **Add-on** berbayar terpisah — Integrasi CRM (Google Sheets, HubSpot) *segera hadir*, dengan pendaftaran minat.

### Panel pemilik (`panel.`)
Operasional (workspace, domain kustom, pengguna, kartu), **produksi** (pesanan, batch, encode NFC, quality control, kirim),
**bisnis** (paket & harga, keuangan & MRR, voucher, katalog produk kartu, ongkir, lanyard & jenis kontak, pengumuman), dan sistem
(staf & peran, audit log, kesehatan sistem). Menu mengikuti izin setiap staf.

**Email blast** (promo, izin `comms.manage`): editor markdown + gambar, pratinjau, kirim uji, jadwal, kirim bertahap di
antrean `mail` (laju `BLAST_PER_MINUTE`), tautan & one-click berhenti berlangganan. Gambar disimpan di disk `blast`:
`BLAST_DISK_DRIVER=s3` → folder `blast/` di bucket `AWS_BUCKET` (URL dari `AWS_URL`). **Bucket policy wajib mengizinkan
baca publik (`s3:GetObject`) untuk `blast/*`**, kalau tidak gambar tidak tampil di email.

**Builder bio link** (`/cards/{token}/bio`): desktop 3 panel — susunan blok + pustaka (klik/seret), preview ponsel yang bisa
diklik (pilih blok, tombol "+" sisip, seret urutkan), dan pengaturan hanya untuk blok terpilih; ponsel/tablet memakai bottom
sheet. Urungkan/ulangi per sesi (Ctrl+Z / Ctrl+Shift+Z), status "Belum disimpan", peringatan sebelum keluar, templat bagian
(Konsultan, UMKM, Kreator, Event). Blok: judul bagian, teks, tombol, grid 2–3 kolom, pemisah, gambar, galeri (≤ 10), video,
peta (embed Google Maps dari alamat, dibangun server), simpan kontak, kontak & tautan, ikon sosial, katalog produk ("Pesan via
WA" dibangun server), formulir, testimoni, tanya jawab, hitung mundur. Gambar blok disimpan di disk `bio` (diencode ulang ke
WebP ≤ 1600 px, nama acak): `BIO_DISK_DRIVER=s3` → folder `bio/` di bucket `AWS_BUCKET` (URL dari `AWS_URL`). **Bucket
policy wajib mengizinkan baca publik (`s3:GetObject`) untuk `bio/*`**, kalau tidak gambar tidak tampil di bio link.
Batas paket bio (kartu digital) dibaca dari satu tempat, `App\Support\Bio\BioPlan`: kunci batas paket `bio_blocks`,
`bio_forms`, `bio_form_export`, `bio_theme_custom`, `bio_upgrade_label`.

**Jawaban formulir** (`/forms/{id}/responses`, juga dari kartu & inspector formulir): kolom mengikuti pertanyaan (berkunci ID,
pertanyaan terhapus yang punya jawaban tetap tampil), cari, filter pilihan & tanggal, urut, halaman, ekspor CSV (aman dari
formula) — semua di server. Ringkasan dibaca dari tabel `form_response_daily` & `form_response_stats` yang diperbarui di
transaksi yang sama dengan jawaban; hitung ulang lewat `php artisan tapcard:form-stats [form]` (antrean `low`).

### Keamanan & privasi
Pengguna masuk dengan **Google** (akun dibuat otomatis) atau **kartu NFC + kode akun** 6 angka — bukti kartu dari Web NFC
(UID chip, Chrome Android) atau kunci chip di URL NFC (tap di HP mana pun, termasuk iPhone; tidak ada di QR); kode salah 5×
mengunci 15 menit. **Aktivasi kartu** (`panel.…/aktivasi-kartu`): staf mengaktifkan kartu untuk pelanggan, kode akun dibuat acak, dan
pembayaran ditandai QRIS / manual.
Anti-bot **ALTCHA** (tanpa layanan pihak ketiga), "ingat saya" 7 hari; panel staf terpisah dengan email + password; isolasi data antar-workspace di level query; IP pengunjung hanya disimpan
sebagai hash; CSP ber-nonce; bio tidak diindeks mesin pencari kecuali diizinkan; ekspor & hapus akun mandiri.

---

## Cara kerja

```
 Daftar ──▶ kartu digital aktif ──▶ lengkapi bio link ──▶ bagikan (QR / @nama / WhatsApp)
                                                               │
 Pesan kartu fisik ──▶ bayar ──▶ produksi (batch · encode · QC) ──▶ kirim ──▶ aktivasi ──▶ tap NFC / scan QR
                                                               │
                         pengunjung: lihat bio · Simpan Kontak · Tukar Kontak
                                                               │
                         pemilik: notifikasi · koneksi & pipeline · follow-up · analitik
```

| Alamat | Fungsi |
|---|---|
| `domain` | Landing page: nilai produk, template, demo editor & bio link, harga, FAQ |
| `app.domain` | Aplikasi pengguna: daftar/masuk, kartu, bio link, koneksi, desain, paket |
| `{slug}.domain` / domain kustom | Workspace perusahaan |
| `tap.domain/c/{token}` | Alamat permanen yang tercetak di chip & QR kartu; `/@nama` tautan pendek |
| `panel.domain` | Panel pemilik & produksi (sesi terpisah, khusus staf) |

---

## Teknologi

| Lapisan | Pilihan |
|---|---|
| Backend | Laravel 13 (PHP 8.3) sebagai **API JSON** — PostgreSQL 16 untuk data, cache, antrean, dan sesi |
| Frontend | **Vue 3 SPA** (vue-router, Pinia) + Tailwind CSS v4 + ikon lucide; satu-satunya Blade adalah shell kosong & template email |
| Dibuat sendiri | Encoder QR, NDEF (NFC), vCard, verifikasi ALTCHA, mesin izin & multi-tenant |
| Pembayaran | `app/Services/Payment` — `PaymentService` + kontrak `PaymentGateway`; gateway aktif & semua alamatnya dari env `PAYMENT_*` ([`config/payment.php`](config/payment.php)) |
| Produksi | Nginx + PHP-FPM, Supervisor, Let's Encrypt — instalasi sekali jalan di [`deploy/`](deploy/README.md) |

Prinsip data: setiap entitas punya relasi (foreign key), index, dan constraint `CHECK`; ID publik berupa ULID
(`public_id`), ID numerik tidak pernah muncul di URL. Desain mengikuti token tertutup di `resources/css/tokens.css`
(tanpa gradien/bayangan, tanpa warna hex di luar token) — diperiksa oleh `scripts/check-design.sh`.

---

## Menjalankan di komputer lokal

Prasyarat: PHP 8.3 (`pdo_pgsql`, `gd` + WebP, `intl`, `bcmath`), Composer, Node 22, PostgreSQL 16.

```bash
# PostgreSQL lewat container (sekali saja)
podman run -d --name tapcard-pg -e POSTGRES_USER=tapcard -e POSTGRES_PASSWORD=secret \
  -e POSTGRES_DB=tapcard -p 5432:5432 docker.io/library/postgres:16-alpine
podman exec tapcard-pg psql -U tapcard -c "CREATE DATABASE tapcard_test"

composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed                          # peran & izin, paket, jenis kontak, Pemilik Platform
php artisan db:seed --class=DummyAccountSeeder      # akun demo + kartu & riwayat tap
php artisan storage:link
npm run build                                       # atau `npm run dev` untuk hot reload

php artisan serve --port=8000
php artisan queue:work --queue=critical,taps,notify,default,broadcast,webhooks   # wajib: tap, notifikasi, siaran realtime & webhook
php artisan queue:work long --queue=mail,low       # email blast, impor CSV, render batch, pengumuman, ringkasan formulir
php artisan schedule:work                                          # pengingat, statistik, langganan
```

**Prioritas antrean** (`App\Support\Queues`, `config('tapcard.queues.workers')`, `deploy/supervisor/tapcard.conf`):
`critical` (email reset password, akun dihapus, kartu hilang di-tap, pembayaran) → `taps` → `notify` (notifikasi & email
lain) → `default` dikerjakan satu worker berurutan; `broadcast`, `webhooks`, `mail` (blast) dan `low` (impor CSV, render
batch, pengumuman massal, hitung ulang ringkasan formulir) punya worker sendiri sehingga pekerjaan massal tidak pernah menahan
notifikasi. `mail` & `low` memakai koneksi `long` (`QUEUE_LONG_RETRY_AFTER`, bawaan 1000 dtk) agar job panjang tidak diambil
ulang di tengah jalan. Antrean lama `leads`/`render` ikut dikuras worker `tapcard-low`.

Host lokal memakai `*.localhost` (otomatis ke 127.0.0.1, tanpa edit file hosts): `localhost:8000` (landing),
`app.localhost:8000`, `tap.localhost:8000`, `panel.localhost:8000`, `wbh.localhost:8000` (dokumentasi webhook untuk developer;
webhook gateway pembayaran masuk ke `wbh.<domain>/payment`).

**Akun demo** (di halaman login lokal ada tombol masuk satu klik; staf panel memakai password `password123`):

| Akun | Masuk di |
|---|---|
| `demo@tapcard.test`, `budi@tapcard.test` | `app.localhost:8000` |
| `admin@` (Pemilik Platform), `produksi@`, `support@`, `keuangan@tapcard.test` | `panel.localhost:8000` |

Mode lokal (`APP_ENV=local`, `DEV_LOGIN_CODE` diisi 6 digit): tombol akun dummy aktif di halaman login, pembayaran memakai halaman bayar simulasi, dan email ditulis ke `storage/logs` bila `MAIL_MAILER=log`.

## Pengujian

```bash
composer test                  # PHPUnit — selalu di database lokal tapcard_test
npm test                       # unit test JavaScript
vendor/bin/pint --test         # format kode PHP
sh scripts/check-design.sh     # aturan desain & tombol
```

Tes PHP dijalankan lewat `bash scripts/test.sh` (atau `composer test`), yang memakai kunci `.git/tapcard-test.lock` agar dua proses tidak berebut database `tapcard_test`. Jika kunci masih dipegang, skrip menunggu hingga 15 menit lalu menampilkan pemegangnya. Tambahkan `--clock` untuk menjalankan seluruh tes pada jam rawan WIB (`TEST_CLOCK`), atau `--clock=<waktu ISO>` untuk jam lain; argumen lain diteruskan ke PHPUnit, misalnya `bash scripts/test.sh tests/Feature/ApiKeyGateTest.php`.

## Struktur proyek

```
app/
  Actions/        alur bisnis (aktivasi kartu, checkout, pembayaran, kartu digital, auth…)
  Authz/          katalog izin, peran, fitur paket
  Http/           controller API per konteks: Public (tap.), Workspace (app.), Platform (panel.), Auth
  Support/        QR, NDEF, vCard, ALTCHA, desain kartu (template, geometri, validasi), tabel server-side
database/         migrasi (relasi, index, CHECK) & seeder
resources/js/
  pages/          public · auth · workspace · admin · marketing  (<Halaman>/index.vue)
  components/     ui (dasar) · studio (editor) · cards · billing · marketing · admin · …
  api/ stores/ composables/ lib/ router/
resources/css/tokens.css   satu-satunya sumber warna & ukuran desain
deploy/           instalasi server sekali jalan, rilis, rollback, konfigurasi Nginx/PHP/Supervisor
tests/Feature/    test API & alur end-to-end
```

## Roadmap

| Status | Fitur |
|---|---|
| Sudah ada | Pusat notifikasi aplikasi (tap digabung per jam, lead baru/ditugaskan, tagihan) + email (pengingat masa aktif H-30/H-7/H-1, invoice & lunas, kartu hilang di-tap, webhook nonaktif); kuitansi PDF |
| Sudah ada | Realtime Reverb (antrean `broadcast` sendiri), Redis untuk antrean & cache lewat `deploy/enable-redis.sh` |
| Sudah ada | Webhook keluar (HMAC, kirim ulang, log) + webhook masuk & dokumentasi publik di `wbh.{domain}` |
| Berikutnya | 2FA (aplikasi authenticator) untuk staf panel; Panitia Event menugaskan lead; tautkan Google dari subdomain perusahaan |
| Segera hadir | Merchandise; integrasi WhatsApp, Telegram, HubSpot, Google Sheets, Zoho, Salesforce (daftar minat sudah dibuka) |
| Direncanakan | Apple / Google Wallet untuk kartu digital, NTAG 424 DNA (tap anti-salin), SSL otomatis untuk domain kustom |
