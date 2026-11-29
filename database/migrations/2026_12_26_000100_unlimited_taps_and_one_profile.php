<?php

use App\Support\Billing\DigitalTiers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 1) Kuota tap kartu fisik perusahaan dihapus: semua kartu tanpa batas tap. Kolom `tap_quota` / `tap_used` /
 *    `tap_quota_alert` dibiarkan (tidak dipakai lagi, dikosongkan) agar rollback & data lama aman; masa pakai 6 bulan
 *    (`valid_until`) tidak disentuh.
 * 2) Semua paket kartu digital (+ Personal Pro lama) = 1 profil per akun. Profil yang sudah ada tidak dihapus;
 *    pengguna yang sudah punya lebih dari 1 hanya tidak bisa menambah profil baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('cards')->where(fn ($q) => $q->whereNotNull('tap_quota')->orWhere('tap_used', '<>', 0)->orWhere('tap_quota_alert', '<>', 0))
            ->update(['tap_quota' => null, 'tap_used' => 0, 'tap_quota_alert' => 0]);

        $keys = [...array_keys(DigitalTiers::definitions()), ...array_keys(DigitalTiers::SUCCESSORS)];
        foreach (DB::table('plans')->whereIn('key', $keys)->get(['id', 'limits']) as $plan) {
            $limits = json_decode((string) $plan->limits, true) ?: [];
            $limits['profiles_per_user'] = 1;
            DB::table('plans')->where('id', $plan->id)->update(['limits' => json_encode($limits), 'updated_at' => now()]);
        }

        DB::table('tenants')->where('type', 'personal')->orderBy('id')->pluck('id')
            ->each(fn ($id) => Cache::forget("t{$id}:plan"));
        Cache::forget('showcase:v13');
    }

    /** Tidak dibalik: kuota tap lama & batas 3 profil Pro+ tidak dikembalikan. */
    public function down(): void {}
};
