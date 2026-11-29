<?php

namespace App\Support\Domains;

use App\Authz\PlanFeatures;
use App\Enums\TenantType;
use App\Models\Card;
use App\Models\Tenant;
use App\Models\TenantDomain;
use Illuminate\Support\Facades\Cache;

/**
 * Domain sendiri bio link (Pro+): `kartu.namaanda.com` → profil publik satu kartu. Disajikan hanya bila domain sudah
 * terverifikasi (TXT), workspace personal tidak ditangguhkan, dan paket masih mencakup `bio_domain`. Paket turun →
 * domain berhenti menyajikan (pengunjung diarahkan ke tautan kartu biasa) tetapi konfigurasinya tetap tersimpan.
 */
final class BioDomains
{
    /** Domain TapCard sendiri & host yang tidak boleh didaftarkan. */
    public static function reserved(string $domain): bool
    {
        $base = strtolower((string) config('tapcard.base_domain'));
        $app = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $resolver = strtolower((string) parse_url((string) config('tapcard.resolver_url'), PHP_URL_HOST));
        foreach (array_filter([$base, $app, $resolver]) as $own) {
            if ($domain === $own || str_ends_with($domain, '.'.$own)) {
                return true;
            }
        }

        return in_array($domain, ['localhost'], true) || str_ends_with($domain, '.localhost') || str_ends_with($domain, '.local')
            || (bool) preg_match('/(^|\.)(tapcard\.(id|com|co\.id|app))$/', $domain);
    }

    public static function normalize(string $input): string
    {
        return strtolower(trim((string) preg_replace('#^https?://#i', '', rtrim(trim($input), '/'))));
    }

    /**
     * Host → situs bio (cache 5 menit). null = bukan domain bio.
     *
     * @return array{domain:string, token:string, serving:bool}|null
     */
    public static function lookup(string $host): ?array
    {
        $site = Cache::remember(self::key($host), 300, function () use ($host) {
            $d = TenantDomain::where('domain', $host)->whereNotNull('card_id')->first(['id', 'tenant_id', 'card_id', 'status']);
            if (! $d) {
                return [];
            }
            $card = Card::acrossTenants()->find($d->card_id, ['id', 'card_token', 'tenant_id']);
            $tenant = Tenant::find($d->tenant_id);

            return $card && $tenant ? ['domain' => $host, 'token' => $card->card_token, 'tenant_id' => $tenant->id, 'active' => $d->status === 'active'] : [];
        });
        if (! $site) {
            return null;
        }
        $tenant = Tenant::find($site['tenant_id']);

        return ['domain' => $site['domain'], 'token' => $site['token'], 'serving' => $site['active'] && $tenant !== null && self::allowed($tenant)];
    }

    /** Paket & status workspace mengizinkan domain bio disajikan. */
    public static function allowed(Tenant $tenant): bool
    {
        return $tenant->type === TenantType::Personal && ! $tenant->isSuspended() && PlanFeatures::has($tenant, 'bio_domain');
    }

    public static function forget(string $domain): void
    {
        Cache::forget(self::key($domain));
        Cache::forget("tenant:domain:$domain");
        Cache::forget('caddy-ask:'.$domain);
    }

    private static function key(string $host): string
    {
        return 'bio:domain:'.strtolower($host);
    }
}
