<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;

/**
 * Model Tenant per ID di cache (atribut mentah, 60 detik) — dipakai pemecah host & middleware workspace, yang tadinya
 * query `tenants` ulang di SETIAP request. Dibuang otomatis saat tenant berubah lewat Eloquent (lihat Tenant::booted);
 * perubahan via query builder massal paling lama terlihat 60 detik kemudian (TTL sengaja pendek).
 * Cache hanya menyimpan array (bukan objek), sesuai cache.serializable_classes = false.
 */
final class TenantCache
{
    public const TTL = 60;

    public static function find(?int $id): ?Tenant
    {
        if (! $id) {
            return null;
        }
        $attrs = Cache::get(self::key($id));
        if (! is_array($attrs)) {
            $tenant = Tenant::find($id); // soft delete ikut tersaring
            if (! $tenant) {
                return null; // yang tidak ada tidak di-cache
            }
            Cache::put(self::key($id), $attrs = $tenant->getAttributes(), self::TTL);
        }

        return (new Tenant)->newFromBuilder($attrs);
    }

    public static function forget(int $id): void
    {
        Cache::forget(self::key($id));
    }

    private static function key(int $id): string
    {
        return "tenant:model:$id";
    }
}
