<?php

namespace App\Support;

use App\Models\Card;
use Illuminate\Support\Facades\DB;

/**
 * Kuota tap kartu fisik perusahaan (config tapcard.company_card.tap_quota per periode 6 bulan; diisi saat aktivasi &
 * perpanjangan — ActivateCard / ApplyPayment::cardRenewalPaid). Kartu digital tidak punya kuota tap.
 * `tap_quota` null = tanpa batas.
 */
final class TapQuota
{
    /** Apakah kuota kartu masih tersisa (tanpa memakai kuota)? */
    public static function available(int $cardId, ?int $tenantId = null): bool
    {
        return DB::table('cards')->where('id', $cardId)->where(fn ($q) => $q->whereNull('tap_quota')->orWhereColumn('tap_used', '<', 'tap_quota'))->exists();
    }

    /** @return array{quota:?int, used:int, remaining:?int, exhausted:bool} */
    public static function of(Card $card): array
    {
        $quota = $card->tap_quota === null || $card->isDigital() ? null : (int) $card->tap_quota;
        $used = (int) $card->tap_used;

        return ['quota' => $quota, 'used' => $used, 'remaining' => $quota === null ? null : max(0, $quota - $used),
            'exhausted' => $quota !== null && $used >= $quota];
    }
}
