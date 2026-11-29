<?php

namespace App\Support\Bio;

use App\Actions\Profiles\ProvisionCardProfile;
use App\Authz\PlanFeatures;
use App\Models\Card;
use App\Models\Plan;
use App\Models\Profile;
use App\Models\Tenant;
use App\Support\Billing\DigitalTiers;

/**
 * Satu-satunya tempat aturan paket fitur bio link (dibaca builder lewat meta `plan` & ditegakkan server).
 * Sumber: batas paket tenant (plans.limits / tenants.limit_overrides) dengan kunci:
 *   - bio_blocks        list jenis blok yang boleh ditambah, null/absen = semua (BioBlocks::TYPES)
 *   - bio_forms         jumlah maks. blok formulir per bio link, null/absen = tanpa batas, 0 = tidak boleh
 *   - bio_form_export   bool — ekspor CSV jawaban formulir, null/absen = boleh
 *   - bio_theme_custom  bool — warna aksen & font bebas (preset tema tetap boleh), null/absen = boleh
 *   - bio_theme_presets bool — pilihan preset tema selain bawaan (onyx), null/absen = boleh
 *   - bio_upgrade_label teks paket berikutnya, mis. "Bisnis" (cadangan untuk petunjuk "Tersedia di paket …")
 * Kartu fisik (personal & perusahaan): selalu semua boleh. Kartu digital: kunci di atas dibaca dari paket tenant —
 * paket kartu digital cukup mengisi nilainya; kunci yang tidak diisi = boleh.
 * `unlock` = paket termurah yang dijual yang membuka tiap fitur yang terkunci ({key, name}) — untuk "Buka di paket X".
 */
final class BioPlan
{
    /** @return array{blocks: list<string>|null, forms: int|null, form_export: bool, theme_custom: bool, theme_presets: bool, upgrade: string, unlock: array} */
    public static function rules(Profile $profile): array
    {
        $tenant = Tenant::find($profile->tenant_id);
        $digital = Card::acrossTenants()->where('profile_id', $profile->id)->where('form', Card::DIGITAL)
            ->whereIn('status', ProvisionCardProfile::OWNING)->exists();
        if (! $digital || ! $tenant) {
            return self::all(); // kartu fisik (personal & perusahaan): semua fitur bio
        }
        $rules = self::fromLimits(PlanFeatures::effective($tenant)['limits']);

        return $rules + ['unlock' => self::unlocks($rules)];
    }

    /** Aturan bio dari batas paket (plans.limits / override). */
    public static function fromLimits(array $limits): array
    {
        $limit = fn (string $k) => $limits[$k] ?? null;
        $blocks = $limit('bio_blocks');

        return [
            'blocks' => is_array($blocks) ? array_values(array_intersect(BioBlocks::TYPES, $blocks)) : null,
            'forms' => is_numeric($limit('bio_forms')) ? max(0, (int) $limit('bio_forms')) : null,
            'form_export' => $limit('bio_form_export') === null ? true : (bool) $limit('bio_form_export'),
            'theme_custom' => $limit('bio_theme_custom') === null ? true : (bool) $limit('bio_theme_custom'),
            'theme_presets' => $limit('bio_theme_presets') === null ? true : (bool) $limit('bio_theme_presets'),
            'upgrade' => is_string($limit('bio_upgrade_label')) ? $limit('bio_upgrade_label') : 'yang lebih tinggi',
        ];
    }

    public static function all(): array
    {
        return ['blocks' => null, 'forms' => null, 'form_export' => true, 'theme_custom' => true, 'theme_presets' => true,
            'upgrade' => 'yang lebih tinggi', 'unlock' => ['blocks' => [], 'forms' => null, 'form_export' => null, 'theme_custom' => null, 'theme_presets' => null]];
    }

    /**
     * Paket termurah (yang dijual) yang membuka setiap fitur yang sekarang terkunci.
     *
     * @return array{blocks: array<string, array{key:string,name:string}|null>, forms: ?array, form_export: ?array, theme_custom: ?array, theme_presets: ?array}
     */
    private static function unlocks(array $rules): array
    {
        $plans = DigitalTiers::forSale()->map(fn (Plan $p) => [$p, self::fromLimits($p->limits ?? [])]);
        $cheapest = function (callable $test) use ($plans) {
            $hit = $plans->first(fn ($x) => $test($x[1]));

            return $hit ? ['key' => $hit[0]->key, 'name' => $hit[0]->name] : null;
        };
        $locked = $rules['blocks'] === null ? [] : array_values(array_diff(BioBlocks::TYPES, $rules['blocks']));

        return [
            'blocks' => collect($locked)->mapWithKeys(fn ($t) => [$t => $cheapest(fn ($r) => self::allows($r, $t))])->all(),
            // formulir: paket termurah yang mengizinkan lebih banyak formulir dari paket sekarang
            'forms' => $rules['forms'] === null ? null : $cheapest(fn ($r) => self::allows($r, 'form') && ($r['forms'] === null || $r['forms'] > $rules['forms'])),
            'form_export' => $rules['form_export'] ? null : $cheapest(fn ($r) => $r['form_export']),
            'theme_custom' => $rules['theme_custom'] ? null : $cheapest(fn ($r) => $r['theme_custom']),
            'theme_presets' => $rules['theme_presets'] ? null : $cheapest(fn ($r) => $r['theme_presets']),
        ];
    }

    /** Nama paket untuk petunjuk "Tersedia di paket …": paket termurah yang membuka fitur itu, cadangan `upgrade`. */
    public static function label(array $rules, string $feature, ?string $block = null): string
    {
        $u = $block ? ($rules['unlock']['blocks'][$block] ?? null) : ($rules['unlock'][$feature] ?? null);

        return $u['name'] ?? $rules['upgrade'];
    }

    public static function allows(array $rules, string $type): bool
    {
        return $rules['blocks'] === null || in_array($type, $rules['blocks'], true);
    }
}
