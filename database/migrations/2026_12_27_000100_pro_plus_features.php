<?php

use App\Support\Billing\DigitalTiers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Fitur Pro+ (DigitalTiers::PRO_PLUS): domain sendiri bio link, analitik lanjutan, pixel & SEO, balasan otomatis
 * formulir, jadwal tampil blok. Ditambahkan ke `plans.features` paket digital (aktif hanya di Pro+; paket lain false).
 * Paket lain (perusahaan) tidak disentuh: PlanGate selalu mengizinkan workspace perusahaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $defs = DigitalTiers::definitions();
        foreach (DB::table('plans')->whereIn('key', [...array_keys($defs), ...array_keys(DigitalTiers::SUCCESSORS)])->get(['id', 'key', 'features']) as $plan) {
            $features = json_decode((string) $plan->features, true) ?: [];
            $source = ($defs[$plan->key] ?? $defs[DigitalTiers::SUCCESSORS[$plan->key] ?? ''] ?? [3 => []])[3];
            foreach (DigitalTiers::PRO_PLUS as $f) {
                $features[$f] = (bool) ($source[$f] ?? false);
            }
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features), 'updated_at' => now()]);
        }
        DB::table('tenants')->where('type', 'personal')->orderBy('id')->pluck('id')->each(fn ($id) => Cache::forget("t{$id}:plan"));
        Cache::forget('showcase:v13');
    }

    public function down(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = array_diff_key(json_decode((string) $plan->features, true) ?: [], array_flip(DigitalTiers::PRO_PLUS));
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }
};
