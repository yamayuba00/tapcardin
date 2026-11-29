<?php

namespace App\Support\Bio;

use App\Actions\Profiles\ProvisionCardProfile;
use App\Authz\PlanFeatures;
use App\Models\Card;
use App\Models\Profile;
use App\Models\Tenant;

/**
 * Satu-satunya tempat aturan paket fitur bio link (dibaca builder lewat meta `plan` & ditegakkan server).
 * Sumber: batas paket tenant (plans.limits / tenants.limit_overrides) dengan kunci:
 *   - bio_blocks        list jenis blok yang boleh ditambah, null/absen = semua (BioBlocks::TYPES)
 *   - bio_forms         jumlah maks. blok formulir per bio link, null/absen = tanpa batas, 0 = tidak boleh
 *   - bio_form_export   bool — ekspor CSV jawaban formulir, null/absen = boleh
 *   - bio_theme_custom  bool — warna aksen & font bebas (preset tema tetap boleh), null/absen = boleh
 *   - bio_upgrade_label teks paket yang membuka fitur, mis. "Digital 49rb" (untuk petunjuk "Tersedia di paket …")
 * Kartu fisik (personal & perusahaan): selalu semua boleh. Kartu digital: kunci di atas dibaca dari paket tenant —
 * paket kartu digital cukup mengisi nilainya; kunci yang tidak diisi = boleh.
 */
final class BioPlan
{
    /** @return array{blocks: list<string>|null, forms: int|null, form_export: bool, theme_custom: bool, upgrade: string} */
    public static function rules(Profile $profile): array
    {
        $tenant = Tenant::find($profile->tenant_id);
        $limit = fn (string $k) => $tenant ? (PlanFeatures::effective($tenant)['limits'][$k] ?? null) : null;
        $digital = Card::acrossTenants()->where('profile_id', $profile->id)->where('form', Card::DIGITAL)
            ->whereIn('status', ProvisionCardProfile::OWNING)->exists();
        if (! $digital) {
            return self::all(); // kartu fisik (personal & perusahaan): semua fitur bio
        }
        $blocks = $limit('bio_blocks');

        return [
            'blocks' => is_array($blocks) ? array_values(array_intersect(BioBlocks::TYPES, $blocks)) : null,
            'forms' => is_numeric($limit('bio_forms')) ? max(0, (int) $limit('bio_forms')) : null,
            'form_export' => $limit('bio_form_export') === null ? true : (bool) $limit('bio_form_export'),
            'theme_custom' => $limit('bio_theme_custom') === null ? true : (bool) $limit('bio_theme_custom'),
            'upgrade' => is_string($limit('bio_upgrade_label')) ? $limit('bio_upgrade_label') : 'yang lebih tinggi',
        ];
    }

    public static function all(): array
    {
        return ['blocks' => null, 'forms' => null, 'form_export' => true, 'theme_custom' => true, 'upgrade' => 'yang lebih tinggi'];
    }

    public static function allows(array $rules, string $type): bool
    {
        return $rules['blocks'] === null || in_array($type, $rules['blocks'], true);
    }
}
