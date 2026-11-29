<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Ringkasan harian analitik lanjutan per kartu per dimensi (lihat App\Support\Analytics\CardDims). */
class CardDailyDim extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'n' => 'integer'];
    }
}
