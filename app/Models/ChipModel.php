<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Master seri chip NFC (NTAG213/215/216/424 dan seri lain yang ditambah di panel): modal & harga jual langsung. */
class ChipModel extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_cost' => 'integer', 'direct_price' => 'integer', 'sort' => 'integer', 'is_active' => 'boolean'];
    }

    public static function present(self $c): array
    {
        return ['id' => $c->public_id, 'key' => $c->key, 'name' => $c->name, 'unit_cost' => $c->unit_cost, 'direct_price' => $c->direct_price,
            'sort' => $c->sort, 'is_active' => $c->is_active];
    }
}
