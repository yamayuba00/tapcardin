<?php

return [
    // TRD §4.6 — semua host diturunkan dari base domain (domain.com di produksi).
    'base_domain' => env('TAPCARD_BASE_DOMAIN', 'domain.com'),

    // URL permanen yang tercetak di chip & QR. Tidak boleh berubah seumur hidup kartu.
    'resolver_url' => rtrim(env('TAPCARD_RESOLVER_URL', 'https://tap.domain.com'), '/'),

    'uid_pepper' => env('TAPCARD_UID_PEPPER'),
    'ip_pepper' => env('TAPCARD_IP_PEPPER'),

    // Subdomain panel pemilik & produksi (panel.domain.com). Host lama `admin.` dialihkan ke sini.
    'panel_subdomain' => env('TAPCARD_PANEL_SUBDOMAIN', 'panel'),

    // Tiket dukungan: target respons pertama (jam) per prioritas — pelanggan paket dengan dukungan prioritas dihitung separuhnya;
    // lampiran maksimal 1 MB per file; tiket yang menunggu pengguna ditutup otomatis setelah `autoclose_days` hari.
    'tickets' => [
        'sla_hours' => ['high' => 4, 'medium' => 24, 'low' => 48],
        'attachment_max_kb' => 1024,
        'attachment_max_files' => 3,
        'attachment_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'autoclose_days' => 7,
    ],

    'admin_session_cookie' => env('ADMIN_SESSION_COOKIE', 'tapcard_admin'),
    'admin_reverify_hours' => 12,

    'seed_platform_owner_email' => env('SEED_PLATFORM_OWNER_EMAIL'),
    'seed_platform_owner_password' => env('SEED_PLATFORM_OWNER_PASSWORD'),

    // Kode OTP tetap untuk pengembangan lokal (diabaikan jika APP_ENV bukan local).
    'dev_login_code' => env('DEV_LOGIN_CODE'),

    // ALTCHA anti-bot di login/daftar/lupa password. max_number = tingkat kesulitan (±0,2–1 dtk di ponsel).
    'altcha' => [
        'enabled' => (bool) env('ALTCHA_ENABLED', true),
        'key' => env('ALTCHA_HMAC_KEY'), // kosong = diturunkan dari APP_KEY
        'max_number' => (int) env('ALTCHA_MAX_NUMBER', 100000),
    ],

    // "Ingat saya" = cookie login 7 hari; tanpa centang, sesi berakhir mengikuti SESSION_LIFETIME.
    'remember_minutes' => (int) env('AUTH_REMEMBER_MINUTES', 60 * 24 * 7),

    'consent_text_version' => 'v1',

    // Tap berulang dari pengunjung yang sama (IP + browser) ke kartu yang sama dalam N menit dihitung sekali —
    // refresh/spam tidak menggelembungkan statistik & tidak mengirim notifikasi berulang. 0 = hitung semua.
    // editor merchandise (jaket, kaos, mug, ...) — false = tampil "Segera hadir", belum bisa dipakai
    'merch_enabled' => (bool) env('MERCH_ENABLED', false),

    'tap_dedupe_minutes' => (int) env('TAP_DEDUPE_MINUTES', 30),

    // Alarm email ke pemilik platform (tapcard:alert, tiap 5 menit) saat pemeriksaan tapcard:health gagal.
    // Kosong = semua staf aktif berperan Pemilik Platform. Isi (dipisah koma) agar tetap terkirim walau database mati.
    'alert' => [
        'emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALERT_EMAILS', ''))))),
        'errors_15m' => (int) env('ALERT_ERRORS_15M', 10),  // error server dalam 15 menit sebelum dianggap masalah
        'remind_hours' => (int) env('ALERT_REMIND_HOURS', 6),
    ],

    // Aplikasi native (iOS/Android): login token, versi minimum, dan tautan universal ke aplikasi.
    'mobile' => [
        'min_version' => env('MOBILE_MIN_VERSION', ''),       // mis. 1.2.0 — versi lebih lama mendapat 426 upgrade_required
        'latest_version' => env('MOBILE_LATEST_VERSION', ''),
        // /api/mobile/v1: izinkan aplikasi menulis chip NFC kartu fisik milik pemegang (URL berkunci chip ikut di balasan kartu). Mati = hanya baca.
        'nfc_write' => (bool) env('MOBILE_NFC_WRITE', false),
        'nfc_write_per_day' => (int) env('MOBILE_NFC_WRITE_PER_DAY', 3), // sesi tulis chip per kartu per 24 jam
        'google_client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_GOOGLE_CLIENT_IDS', ''))))),
        'ios_app_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_IOS_APP_IDS', ''))))),   // TEAMID.id.tapco.app
        'android_package' => env('MOBILE_ANDROID_PACKAGE', ''),                                                              // id.tapco.app
        'android_sha256' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_ANDROID_SHA256', ''))))),
    ],

    // Cache halaman kartu publik (/c/{token}). 0 = mati (bawaan): tiap tap mencatat di server dan HTML tidak di-cache.
    // > 0 = HTML profil aktif (tanpa pixel) boleh di-cache edge/Nginx `ttl` detik, tap dicatat beacon dari browser —
    // beban PHP per tap turun drastis. Perubahan profil tampil paling lama `ttl` detik kemudian. Lihat deploy/nginx/card-cache.conf.
    'card_cache' => [
        'ttl' => (int) env('CARD_CACHE_TTL', 0),
        'swr' => (int) env('CARD_CACHE_SWR', 30), // stale-while-revalidate (detik)
    ],

    // Google Tag Manager hanya di beranda marketing (bukan app, panel, atau halaman kartu pengguna). Kosong = mati.
    // Di luar production kosong kecuali GTM_ID diisi, agar data uji tidak masuk ke kontainer produksi.
    // QR pada stok jual langsung (dicetak sama untuk semua kartu): tujuan bersama. Kosong = situs utama dengan penanda sumber.
    'stock_qr_url' => env('STOCK_QR_URL', ''),
    // Push aplikasi mobile (FCM HTTP v1): path berkas JSON akun layanan Firebase, atau isi JSON-nya (boleh base64). Kosong = push mati.
    'push' => ['fcm_credentials' => env('FCM_CREDENTIALS', '')],
    'gtm_id' => env('GTM_ID', env('APP_ENV') === 'production' ? 'GTM-KB9SXR9H' : ''),

    // Pantauan proses latar (scheduler, worker, Reverb). Aktif di produksi; HEARTBEAT_URL = ping dead-man's-switch
    // (mis. https://hc-ping.com/<uuid>) yang dikirim tapcard:watchdog tiap menit selama semuanya sehat.
    'ops' => [
        'watch' => (bool) env('OPS_WATCH', env('APP_ENV') === 'production'),
        'heartbeat_url' => env('HEARTBEAT_URL', ''),
    ],

    // Backup database harian ke disk `backups` (S3, folder backups/ — privat, di luar policy publik). Kosong = mati.
    'backup' => [
        'disk' => env('BACKUP_DISK'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),
        // pg_dump butuh koneksi langsung; isi bila DB_PORT mengarah ke PgBouncer (mis. 6432 → 5432)
        'db_host' => env('BACKUP_DB_HOST'),
        'db_port' => env('BACKUP_DB_PORT'),
    ],

    // Pesanan "menunggu pembayaran" dibatalkan otomatis setelah N hari (pengingat sehari sebelumnya).
    'orders' => [
        'unpaid_cancel_days' => max(2, (int) env('ORDER_UNPAID_CANCEL_DAYS', 3)),
        // pesanan berstatus dikirim tanpa konfirmasi pemesan ditandai diterima otomatis setelah sekian hari
        'auto_deliver_days' => max(3, (int) env('ORDER_AUTO_DELIVER_DAYS', 10)),
    ],

    // Kartu digital tanpa kuota tap (penyalahgunaan dibatasi throttle `tap`); fitur bio mengikuti paket workspace
    // personal (App\Support\Billing\DigitalTiers). Tap yang dicatat = tap unik (tap_dedupe_minutes), bot tidak dihitung.
    // Masa pakai kartu hasil penjualan langsung: dihitung dari aktivasi, lalu tenggang sebelum nonaktif.
    'card_period' => [
        'months' => 6,
        'grace_days' => 7,
        'renewal_price' => (int) env('CARD_RENEWAL_PRICE', 150000), // PLACEHOLDER: bisa diubah di panel → Katalog
    ],
    // kartu fisik perusahaan: masa pakai 6 bulan per periode (card_period); tap tanpa batas
    'company_card' => [
        // potongan per kartu fisik untuk pesanan dari workspace perusahaan (Rp)
        'order_discount' => (int) env('COMPANY_CARD_ORDER_DISCOUNT', 20000),
    ],
    'digital_card' => [
        'bio_pages' => 1, // semua paket kartu digital; kartu fisik: BioBlocks::MAX_PAGES
    ],

    // Kebijakan refund (nominal dalam rupiah). Refund ≥ owner_threshold harus disetujui Pemilik Platform.
    'refund' => [
        'owner_threshold' => (int) env('REFUND_OWNER_THRESHOLD', 500000),
        'claim_window_days' => (int) env('REFUND_CLAIM_WINDOW_DAYS', 7),            // klaim cacat / salah cetak setelah barang tiba
        'not_delivered_after_days' => (int) env('REFUND_NOT_DELIVERED_AFTER_DAYS', 14), // "tidak sampai" baru bisa diajukan setelah N hari dikirim
        'approval_ttl_days' => (int) env('APPROVAL_TTL_DAYS', 3),                   // permintaan persetujuan kedaluwarsa bila tak diputuskan
    ],

    // Tanda risiko pesanan sebelum produksi. Pesanan bertanda risiko menunggu tinjauan staf.
    'risk' => [
        'high_value' => (int) env('ORDER_RISK_HIGH_VALUE', 2000000),
        'new_account_days' => 7,
        'new_account_value' => (int) env('ORDER_RISK_NEW_ACCOUNT_VALUE', 500000),
        'same_address_orders' => 3,
        'same_user_burst' => 5,
        // kata yang memicu tinjauan (pisahkan dengan koma), mis. nama merek yang tidak boleh dicetak
        'blocked_terms' => array_values(array_filter(array_map('trim', explode(',', (string) env('ORDER_RISK_TERMS', ''))))),
    ],

    // Nomor WhatsApp tim sales untuk tombol "Hubungi Sales" di landing (kode negara, angka saja, mis. 6281234567890).
    // Kosong → tombol disembunyikan.
    'sales_whatsapp' => preg_replace('/\D/', '', (string) env('TAPCARD_SALES_WHATSAPP', '')),

    // Email transaksional: asal gambar (logo) yang bisa diakses publik — kosong = APP_URL; tautan "Pusat bantuan"
    // di footer — kosong = WhatsApp sales bila diisi, selain itu situs utama.
    'mail' => [
        'asset_url' => env('MAIL_ASSET_URL'),
        'help_url' => env('MAIL_HELP_URL'),
    ],

    // Render server landing page (Vue SSR lewat node, hasil di-cache). Mati → landing tetap SPA biasa.
    'ssr' => [
        'enabled' => (bool) env('LANDING_SSR', true),
        'node' => env('LANDING_SSR_NODE', 'node'),
        'timeout' => (float) env('LANDING_SSR_TIMEOUT', 5),
    ],

    'reserved_slugs' => [
        'www', 'app', 'admin', 'panel', 'tap', 'ws', 'api', 'mail', 'help', 'status', 'docs', 'blog',
        'cdn', 'static', 'staging', 'dev', 'support', 'billing', 'login', 'auth', 'wbh',
    ],

    // Webhook keluar: tujuan di jaringan internal (localhost, 10.x, 192.168.x) hanya boleh di APP_ENV=local
    'webhooks' => [
        'allow_private' => (bool) env('WEBHOOKS_ALLOW_PRIVATE', false),
    ],

    // Email blast promo (panel): laju kirim per menit (antrean `mail`, batch 50) & alamat perusahaan di footer email.
    'blast' => [
        'per_minute' => max(1, (int) env('BLAST_PER_MINUTE', 60)),
        'address' => env('MAIL_COMPANY_ADDRESS', 'TapCard · Indonesia'),
    ],

    // Prioritas antrean (App\Support\Queues). Kunci = program supervisor (deploy/supervisor/tapcard.conf), isi = urutan
    // --queue worker itu (kiri = didahulukan). Antrean massal punya worker sendiri agar blast/impor tidak menahan notifikasi.
    // `leads` & `render` = nama lama, ikut dikuras worker low sampai kosong.
    'queues' => [
        'workers' => [
            'tapcard-queue' => ['critical', 'taps', 'notify', 'default'],
            'tapcard-broadcast' => ['broadcast'],
            'tapcard-webhooks' => ['webhooks'],
            'tapcard-mail' => ['mail'],
            'tapcard-exports' => ['exports'],
            'tapcard-low' => ['low', 'leads', 'render'],
        ],
    ],
];
