<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/** Domain kustom workspace (alias {slug}.domain.com) — aktif setelah TXT `_tapcard.{domain}` = token terverifikasi. */
class TenantDomain extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // cache domain → tenant (HostTenant, ResolveWorkspace) ikut berubah saat domain dibuat/diubah/dihapus
        $forget = fn (self $d) => Cache::forget('tenant:domain:'.strtolower((string) $d->domain));
        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'last_checked_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function txtName(): string
    {
        return '_tapcard.'.$this->domain;
    }

    public function txtValue(): string
    {
        return 'tapcard-verify='.$this->verify_token;
    }
}
