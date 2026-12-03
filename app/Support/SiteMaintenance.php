<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Mode maintenance domain utama ({base}, mis. situs pemasaran): hanya host itu yang menampilkan halaman maintenance;
 * app., panel., wbh., tap., status., dan subdomain workspace tidak terpengaruh (lihat MainDomainMaintenance).
 * Disimpan di platform_settings; `until` (opsional) mengakhiri maintenance otomatis.
 */
final class SiteMaintenance
{
    public const KEY = 'maintenance.main';

    private const CACHE = 'site-maintenance';

    /** @return array{enabled:bool, message:string, until:?string, since:?string} */
    public static function state(): array
    {
        $raw = Cache::remember(self::CACHE, 10, fn () => (array) PlatformSetting::get(self::KEY, []));

        return [
            'enabled' => (bool) ($raw['enabled'] ?? false),
            'message' => (string) ($raw['message'] ?? ''),
            'until' => $raw['until'] ?? null,
            'since' => $raw['since'] ?? null,
        ];
    }

    /** Keadaan bila maintenance sedang berlaku sekarang (aktif dan belum lewat `until`), selain itu null. */
    public static function active(): ?array
    {
        $s = self::state();
        if (! $s['enabled'] || ($s['until'] && Carbon::parse($s['until'])->isPast())) {
            return null;
        }

        return $s;
    }

    public static function save(bool $enabled, ?string $message, ?string $until, ?int $by): array
    {
        $before = self::state();
        $state = [
            'enabled' => $enabled,
            'message' => trim((string) $message),
            'until' => $enabled && $until ? Carbon::parse($until)->toIso8601String() : null,
            'since' => $enabled ? ($before['enabled'] && $before['since'] ? $before['since'] : now()->toIso8601String()) : null,
        ];
        PlatformSetting::put(self::KEY, $state, $by);
        Cache::forget(self::CACHE);

        return $state;
    }
}
