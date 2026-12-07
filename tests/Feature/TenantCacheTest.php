<?php

namespace Tests\Feature;

use App\Enums\TenantType;
use App\Models\Plan;
use App\Models\Tenant;
use App\Support\HostTenant;
use App\Support\TenantCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Model Tenant per ID di cache: satu query untuk banyak pemakaian, dibuang saat berubah, tidak menyimpan objek. */
class TenantCacheTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function company(string $slug = 'majujaya'): Tenant
    {
        $owner = $this->makeUser('owner@'.$slug.'.id', 'Owner');

        return Tenant::create(['type' => TenantType::Company, 'name' => 'Maju Jaya', 'slug' => $slug, 'owner_user_id' => $owner->id,
            'status' => 'active', 'plan_id' => Plan::where('key', 'business')->value('id'), 'settings' => Tenant::DEFAULT_SETTINGS]);
    }

    private function tenantQueries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $n = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "tenants"'))->count();
        DB::disableQueryLog();

        return $n;
    }

    public function test_second_lookup_hits_cache_and_returns_a_working_model(): void
    {
        $t = $this->company();
        Cache::flush();
        $this->assertSame(1, $this->tenantQueries(fn () => TenantCache::find($t->id)));
        $this->assertSame(0, $this->tenantQueries(function () use ($t, &$again) {
            $again = TenantCache::find($t->id);
        }));
        $this->assertSame($t->id, $again->id);
        $this->assertTrue($again->exists);
        $this->assertSame(TenantType::Company, $again->type, 'cast enum tetap bekerja');
        $this->assertIsArray($again->settings);
        $this->assertIsArray(Cache::get('tenant:model:'.$t->id), 'hanya array di cache, bukan objek');
    }

    public function test_cache_is_dropped_when_tenant_changes_is_deleted_or_missing(): void
    {
        $t = $this->company();
        TenantCache::find($t->id);
        $t->update(['name' => 'Nama Baru', 'status' => 'suspended']);
        $this->assertSame('Nama Baru', TenantCache::find($t->id)->name);
        $this->assertSame('suspended', TenantCache::find($t->id)->status->value);

        $t->delete();
        $this->assertNull(TenantCache::find($t->id), 'tenant terhapus (soft delete) tidak lagi ditemukan');
        $this->assertNull(TenantCache::find(999999));
        $this->assertNull(TenantCache::find(null));
        $t->restore();
        $this->assertNotNull(TenantCache::find($t->id));
    }

    public function test_slug_and_host_resolution_follow_slug_changes(): void
    {
        $t = $this->company('lama');
        $this->assertSame($t->id, HostTenant::resolve('lama.'.config('tapcard.base_domain'))?->id);
        $t->update(['slug' => 'baru']);
        $this->assertNull(HostTenant::resolve('lama.'.config('tapcard.base_domain')), 'slug lama tidak lagi menunjuk tenant (cache slug dibuang)');
        $this->assertSame($t->id, HostTenant::resolve('baru.'.config('tapcard.base_domain'))?->id);
    }
}
