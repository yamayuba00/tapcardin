<?php

namespace App\Console\Commands;

use App\Actions\Auth\DeleteAccount;
use App\Support\Uptime\StatusPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** BSD §7.5 `tapcard:prune` — OTP, QR dinamis, sesi, cache kedaluwarsa, notifikasi lama. */
class Prune extends Command
{
    protected $signature = 'tapcard:prune';

    protected $description = 'Bersihkan data sementara (retensi TRD §12)';

    public function handle(): int
    {
        $counts = [
            'login_otps' => DB::table('login_otps')->where('created_at', '<', now()->subDay())->delete(),
            'dynamic_qr_tokens' => DB::table('dynamic_qr_tokens')->where('expires_at', '<', now()->subDay())->delete(),
            'sessions' => DB::table('sessions')->where('last_activity', '<', now()->subMinutes(config('session.lifetime'))->timestamp)->delete(),
            'cache' => DB::table('cache')->where('expiration', '<', time())->delete(),
            'notifications (dibaca > 90 hari)' => $this->deleteNotifications(fn () => DB::table('notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays(90))),
            'notifications (belum dibaca > 180 hari)' => $this->deleteNotifications(fn () => DB::table('notifications')->whereNull('read_at')->where('created_at', '<', now()->subDays(180))),
            'monitor_checks (> 90 hari)' => DB::table('monitor_checks')->where('checked_at', '<', now()->subDays(StatusPage::DAYS))->delete(),
            'webhook_deliveries (> 30 hari)' => DB::table('webhook_deliveries')->where('created_at', '<', now()->subDays(30))->delete(),
            // struk antrean offline aplikasi mobile: klien tidak mengulang butir selama itu; sesudahnya baris tak berguna lagi
            'mobile_sync_receipts (> 30 hari)' => $this->deleteChunked('mobile_sync_receipts', 'created_at', now()->subDays(30)),
            'client_errors (> 90 hari)' => DB::table('client_errors')->where('last_seen_at', '<', now()->subDays(90))->delete(),
            'failed_jobs (> 30 hari)' => DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(30))->delete(),
            // jejak audit disimpan 24 bulan (sama dengan retensi tap); invoice & payment_events TIDAK dihapus (arsip keuangan)
            'audit_logs (> 24 bulan)' => $this->deleteChunked('audit_logs', 'created_at', now()->subMonths(24)),
            'data_exports (laporan kedaluwarsa)' => $this->purgeExports(),
            'users (hard delete > 30 hari)' => $this->purgeUsers(),
        ];
        foreach ($counts as $table => $n) {
            $this->line("$table: $n");
        }

        return self::SUCCESS;
    }

    /** Laporan unduhan yang lewat masa berlaku (24 jam): berkas dihapus, lalu barisnya. Yang gagal/menggantung > 2 hari ikut dibersihkan. */
    private function purgeExports(): int
    {
        $rows = DB::table('data_exports')->where(fn ($q) => $q->where('expires_at', '<', now())->orWhere(fn ($w) => $w->whereNull('expires_at')->where('created_at', '<', now()->subDays(2))))->get(['id', 'path']);
        foreach ($rows as $r) {
            if ($r->path) {
                Storage::disk('local')->delete($r->path);
            }
        }
        DB::table('data_exports')->whereIn('id', $rows->pluck('id'))->delete();

        return $rows->count();
    }

    /** Hapus per 5.000 baris (urut kolom waktu → memakai indeks) agar tabel besar tidak terkunci lama. */
    private function deleteChunked(string $table, string $column, \DateTimeInterface $before, int $size = 5000): int
    {
        $total = 0;
        do {
            $ids = DB::table($table)->where($column, '<', $before)->orderBy($column)->limit($size)->pluck('id');
            $total += $ids->isEmpty() ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
        } while ($ids->count() === $size);

        return $total;
    }

    /** Hapus notifikasi per 5.000 baris (urut created_at → memakai indeks) agar tabel besar tidak terkunci lama. */
    private function deleteNotifications(callable $query, int $size = 5000): int
    {
        $total = 0;
        do {
            $ids = $query()->orderBy('created_at')->limit($size)->pluck('id');
            $total += $ids->isEmpty() ? 0 : DB::table('notifications')->whereIn('id', $ids)->delete();
        } while ($ids->count() === $size);

        return $total;
    }

    /** TRD §12 — akun dihapus > 30 hari: data pribadi dihapus permanen, riwayat disimpan tanpa identitas (DeleteAccount). */
    private function purgeUsers(): int
    {
        $ids = DB::table('users')->whereNotNull('deleted_at')->where('deleted_at', '<', now()->subDays(DeleteAccount::RETENTION_DAYS))
            ->where('name', '!=', 'Pengguna dihapus')->pluck('id');
        $ids->each(fn ($id) => DeleteAccount::purge($id));

        return $ids->count();
    }
}
