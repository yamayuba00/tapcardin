<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu blok di halaman bio (simpan kontak, tombol, teks, video, pemisah, atau daftar kontak profil). */
class BioBlock extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'is_visible' => 'boolean', 'sort' => 'integer', 'show_from' => 'datetime', 'show_until' => 'datetime'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(BioPage::class, 'bio_page_id');
    }
}
