<?php

namespace App\Support\Billing;

use App\Authz\PlanFeatures;
use App\Enums\TenantType;
use App\Exceptions\ApiError;
use App\Models\Tenant;

/**
 * Fitur paket kartu digital yang dikunci per paket — hanya berlaku di workspace personal (workspace perusahaan selalu
 * boleh). Terkunci → 403 `plan_feature` + paket termurah yang membukanya (`unlock`), dipakai UI "Buka di paket X".
 */
final class PlanGate
{
    public const FEATURES = [
        'reminders' => 'Follow-up & pengingat',
        'lead_summary' => 'Ringkasan lead',
        'custom_handle' => 'Tautan @nama sendiri',
        'bio_domain' => 'Domain sendiri',
        'advanced_analytics' => 'Analitik lanjutan',
        'pixel_seo' => 'Pixel & SEO',
        'form_autoreply' => 'Balasan otomatis formulir',
        'block_schedule' => 'Jadwal tampil blok',
    ];

    public static function allows(Tenant $tenant, string $feature): bool
    {
        return $tenant->type !== TenantType::Personal || PlanFeatures::has($tenant, $feature);
    }

    public static function require(Tenant $tenant, string $feature): void
    {
        if (self::allows($tenant, $feature)) {
            return;
        }
        $unlock = DigitalTiers::unlockFeature($feature);

        throw new ApiError('plan_feature', (self::FEATURES[$feature] ?? 'Fitur ini').' tersedia di paket '.($unlock['name'] ?? 'yang lebih tinggi').'.', 403,
            ['feature' => $feature, 'unlock' => $unlock]);
    }

    /**
     * Fitur yang terkunci untuk workspace ini → paket termurah yang membukanya ({key, name}).
     *
     * @return array<string, array{key:string,name:string}|null>
     */
    public static function locked(Tenant $tenant): array
    {
        $locked = array_values(array_filter(array_keys(self::FEATURES), fn ($f) => ! self::allows($tenant, $f)));
        if (! $locked) {
            return [];
        }
        $plans = DigitalTiers::forSale();

        return collect($locked)->mapWithKeys(fn ($f) => [$f => DigitalTiers::unlockFeature($f, $plans)])->all();
    }
}
