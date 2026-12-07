<?php

/*
| Payment service — langganan paket dibayar lewat satu gateway yang dipilih di sini.
| Semua nama, alamat, dan perilaku gateway diatur dari env (PAYMENT_*), jadi berganti penyedia cukup mengubah env
| — atau menambah kelas gateway baru di app/Services/Payment/Gateways bila bentuk API-nya berbeda.
|
| driver:
|   simulator — halaman bayar tiruan di aplikasi (lokal & test). Ditolak otomatis di produksi.
|   link      — gateway "payment link" via REST: buat pembayaran → arahkan pengguna ke link/QR → konfirmasi lewat
|               webhook ber-tanda tangan dan/atau cek status ke API (server-to-server).
*/
return [
    // Batas waktu bayar invoice checkout / pesanan / tambahan tap. Lewat → dibatalkan otomatis (tapcard:expire-invoices).
    // Batas bayar di sisi KAMI: tidak dibayar sampai batas ini → invoice batal otomatis (tapcard:expire-invoices, tiap menit). Bawaan 15 menit.
    'invoice_ttl_minutes' => (int) env('PAYMENT_INVOICE_TTL_MINUTES', 15),

    // Setelah pengguna kembali dari halaman bayar gateway, invoice dikunci (bayar ulang/batal/kedaluwarsa ditahan) selama ini
    // sambil menunggu webhook lunas. Lewat dari itu kunci dilepas.
    'confirm_window_minutes' => (int) env('PAYMENT_CONFIRM_WINDOW_MINUTES', 60),

    // Pembayaran yang sudah dilaporkan gateway (pengguna kembali dengan ?paid=1) tetapi belum terkonfirmasi webhook
    // setelah sekian menit → dibuka tinjauan keuangan + email ke pemilik platform (tapcard:payments-stuck).
    'stuck_after_minutes' => max(5, (int) env('PAYMENT_STUCK_AFTER_MINUTES', 15)),

    'driver' => env('PAYMENT_DRIVER', 'simulator'),

    'gateway' => [
        // Ditampilkan ke pengguna ("Pembayaran aman lewat …") dan disimpan sebagai penyedia di invoice/event (maks 16 karakter).
        'name' => env('PAYMENT_GATEWAY_NAME', 'Payment Gateway'),
        'code' => env('PAYMENT_GATEWAY_CODE', 'gateway'),

        // API gateway
        'api_url' => env('PAYMENT_API_URL'),
        'api_key' => env('PAYMENT_API_KEY'),
        'api_key_header' => env('PAYMENT_API_KEY_HEADER', 'X-Api-Key'),
        'create_path' => env('PAYMENT_CREATE_PATH', '/payments'),
        'status_path' => env('PAYMENT_STATUS_PATH', '/payments/{id}'),
        'timeout' => (int) env('PAYMENT_TIMEOUT', 20),
        // Ganti host URL kembali (success/cancel) ke alamat https publik — hanya untuk uji lokal; kosongkan di produksi.
        'return_base_url' => env('PAYMENT_RETURN_BASE_URL'),

        // Metode bayar yang diminta ke gateway & teks yang ditampilkan ke pengguna
        'method' => env('PAYMENT_METHOD', 'QRIS'),
        'method_label' => env('PAYMENT_METHOD_LABEL', 'QRIS — semua e-wallet & mobile banking'),
        // halaman bayar gateway (dalam jam, minimal 1) — invoice di sisi kami sendiri batal lebih dulu (invoice_ttl_minutes)
        'expires_hours' => (int) env('PAYMENT_EXPIRES_HOURS', 1),

        // Webhook: signature (HMAC-SHA256 gaya Svix: header id/timestamp/signature, secret "whsec_…") | token | none.
        // none = isi webhook tidak dipercaya; status selalu dikonfirmasi ulang lewat API gateway.
        'webhook' => [
            'verify' => env('PAYMENT_WEBHOOK_VERIFY', 'signature'),
            'secret' => env('PAYMENT_WEBHOOK_SECRET'),
            'token' => env('PAYMENT_WEBHOOK_TOKEN'),
            'token_header' => env('PAYMENT_WEBHOOK_TOKEN_HEADER', 'X-Webhook-Token'),
            'tolerance' => (int) env('PAYMENT_WEBHOOK_TOLERANCE', 300), // detik, untuk timestamp signature
        ],
    ],
];
