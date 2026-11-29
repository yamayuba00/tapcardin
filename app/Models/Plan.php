<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['limits' => 'array', 'features' => 'array', 'per_seat' => 'boolean', 'is_public' => 'boolean'];
    }

    /**
     * Siklus tagihan yang boleh dipilih: perusahaan hanya per 6 bulan; paket kartu digital per 3 bulan / per tahun;
     * paket personal lama berharga bulanan (Personal Pro, tidak dijual lagi) tetap bulanan/tahunan untuk langganan lama.
     */
    public function cycles(): array
    {
        return match (true) {
            $this->tenant_type === 'company' => ['semiannual'],
            (int) $this->price_monthly > 0 && (int) $this->price_quarterly === 0 => ['monthly', 'yearly'],
            default => ['quarterly', 'yearly'],
        };
    }

    public function isFree(): bool
    {
        return collect($this->cycles())->every(fn ($c) => $this->priceFor($c) === 0);
    }

    public function priceFor(string $cycle): int
    {
        return (int) match ($cycle) {
            'yearly' => $this->price_yearly,
            'semiannual' => $this->price_semiannual,
            'quarterly' => $this->price_quarterly,
            default => $this->price_monthly,
        };
    }
}
