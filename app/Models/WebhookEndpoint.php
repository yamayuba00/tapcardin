<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** URL tujuan webhook milik satu workspace; `secret` terenkripsi dan hanya ditampilkan sekali saat dibuat/dirotasi. */
class WebhookEndpoint extends Model
{
    use BelongsToTenant, HasPublicId;

    public const MAX_PER_WORKSPACE = 10;

    /** Gagal berturut-turut sebanyak ini → endpoint dinonaktifkan otomatis. */
    public const DISABLE_AFTER = 20;

    protected $guarded = ['id'];

    protected $hidden = ['secret', 'previous_secret'];

    /** Lama rahasia lama tetap sah setelah rotasi (jam) — penerima punya waktu mengganti rahasia tanpa kehilangan event. */
    public const ROTATION_GRACE_HOURS = 24;

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'is_active' => 'boolean',
            'secret' => 'encrypted',
            'previous_secret' => 'encrypted',
            'previous_secret_expires_at' => 'datetime',
            'disabled_at' => 'datetime',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    /** Rahasia lama bila masih dalam masa tenggang rotasi. */
    public function graceSecret(): ?string
    {
        return $this->previous_secret && $this->previous_secret_expires_at?->isFuture() ? $this->previous_secret : null;
    }

    public function listens(string $type): bool
    {
        return $type === 'ping' || in_array($type, $this->events ?? [], true);
    }
}
