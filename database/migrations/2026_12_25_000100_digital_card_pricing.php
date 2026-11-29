<?php

use App\Support\Billing\DigitalTiers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Harga baru kartu digital (workspace personal), per 3 bulan / per tahun (tahunan = 4× per 3 bulan − Rp30.000):
 *   Gratis 0 · Basic 59.000/206.000 · Bisnis 99.000/366.000 · Pro 159.000/606.000 · Pro+ 199.000/766.000
 * 1) kolom `plans.price_quarterly` + siklus `quarterly` di langganan;
 * 2) paket digital dibuat/diperbarui (batas & fitur dari DigitalTiers); Personal Pro (49rb/bulan) disembunyikan dari
 *    penjualan, fiturnya = Pro sampai periode berjalan habis, lalu diperpanjang sebagai Pro dengan harga baru.
 *    Langganan & invoice yang sudah ada tidak diubah;
 * 3) kuota tap kartu digital dihapus: semua kartu digital tanpa kuota (tidak ada yang terkunci), tagihan tambahan
 *    tap yang masih terbuka dibatalkan. Kuota kartu fisik perusahaan tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('plans', 'price_quarterly')) {
            Schema::table('plans', fn (Blueprint $t) => $t->bigInteger('price_quarterly')->default(0));
        }
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_cycle_chk');
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_cycle_chk CHECK (cycle IN ('monthly','quarterly','semiannual','yearly'))");

        $now = now();
        $sort = 0;
        foreach (DigitalTiers::definitions() as $key => [$name, $quarterly, $limits, $features]) {
            $row = ['tenant_type' => 'personal', 'name' => $name, 'price_monthly' => 0, 'price_quarterly' => $quarterly,
                'price_yearly' => DigitalTiers::yearly($quarterly), 'price_semiannual' => 0, 'per_seat' => false,
                'limits' => json_encode($limits), 'features' => json_encode($features), 'trial_days' => 0, 'is_public' => true,
                'sort' => $sort++, 'updated_at' => $now];
            DB::table('plans')->where('key', $key)->exists()
                ? DB::table('plans')->where('key', $key)->update($row)
                : DB::table('plans')->insert($row + ['key' => $key, 'created_at' => $now]);
        }
        foreach (DigitalTiers::SUCCESSORS as $key => $to) {
            [, , $limits, $features] = DigitalTiers::definitions()[$to];
            DB::table('plans')->where('key', $key)->update([
                'is_public' => false, 'sort' => $sort++, 'limits' => json_encode($limits), 'features' => json_encode($features), 'updated_at' => $now,
            ]);
        }

        DB::table('cards')->where('form', 'digital')->update(['tap_quota' => null, 'tap_quota_alert' => 0]);
        DB::table('invoices')->where('type', 'topup')->whereIn('status', ['issued', 'overdue'])->update(['status' => 'void', 'updated_at' => $now]);

        DB::table('tenants')->where('type', 'personal')->orderBy('id')->pluck('id')
            ->each(fn ($id) => Cache::forget("t{$id}:plan"));
        Cache::forget('showcase:v12');
        Cache::forget('showcase:v13');
    }

    /** Dibalik sebagian: paket lama tampil lagi, paket digital disembunyikan. Kuota tap lama tidak dikembalikan. */
    public function down(): void
    {
        DB::table('plans')->whereIn('key', array_keys(DigitalTiers::SUCCESSORS))->update(['is_public' => true]);
        DB::table('plans')->whereIn('key', array_diff(array_keys(DigitalTiers::definitions()), [DigitalTiers::FREE]))->update(['is_public' => false]);
        DB::table('subscriptions')->where('cycle', 'quarterly')->update(['cycle' => 'monthly']);
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_cycle_chk');
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_cycle_chk CHECK (cycle IN ('monthly','yearly','semiannual'))");
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('price_quarterly'));
    }
};
