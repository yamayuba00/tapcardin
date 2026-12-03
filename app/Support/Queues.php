<?php

namespace App\Support;

/**
 * Tingkat prioritas antrean. Setiap job/mailable antre menyebut antreannya sendiri lewat konstanta di sini
 * (tidak ada yang jatuh ke `default` tanpa sengaja). Pembagian worker: config('tapcard.queues.workers') dan
 * deploy/supervisor/tapcard.conf — urutan dalam satu worker = urutan prioritas (`--queue=critical,taps,notify,default`).
 *
 * - critical  email keamanan & uang (reset password, akun dihapus, kartu hilang di-tap, pembayaran)
 * - taps      pencatatan tap (volume tinggi, harus cepat agar analitik & notifikasi tap segar)
 * - notify    notifikasi & email transaksional lain ke pengguna
 * - default   kerja latar biasa (cek domain)
 * - broadcast siaran realtime ke Reverb (worker sendiri, sekali coba)
 * - webhooks  webhook keluar ke sistem pelanggan (worker sendiri)
 * - mail      email blast promo massal (worker sendiri, laju dibatasi)
 * - exports   laporan/ekspor yang diminta pengguna dan ditunggu di layar (worker sendiri: tidak menunggu impor/blast, tidak menahan tap)
 * - low       pekerjaan berat/massal yang boleh menunggu: impor CSV, render batch, pengumuman massal, rollup ulang
 *
 * Job lama yang dahulu masuk `leads` / `render` tetap dikuras worker `low` (lihat LEGACY) sampai antrean itu kosong.
 */
final class Queues
{
    public const CRITICAL = 'critical';

    public const TAPS = 'taps';

    public const NOTIFY = 'notify';

    public const DEFAULT = 'default';

    public const BROADCAST = 'broadcast';

    public const WEBHOOKS = 'webhooks';

    public const MAIL = 'mail';

    public const LOW = 'low';

    public const EXPORTS = 'exports';

    /** Koneksi untuk job yang bisa berjalan > 90 dtk (retry_after lebih panjang, lihat config/queue.php). */
    public const LONG = 'long';

    /** Nama antrean lama → tingkat penggantinya. */
    public const LEGACY = ['leads' => self::LOW, 'render' => self::LOW];

    /** Semua antrean yang dipantau (tapcard:health), termasuk antrean lama yang masih dikuras. */
    public static function all(): array
    {
        return array_values(array_unique([...array_merge(...array_values(config('tapcard.queues.workers'))), ...array_keys(self::LEGACY)]));
    }
}
