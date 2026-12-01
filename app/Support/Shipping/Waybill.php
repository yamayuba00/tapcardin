<?php

namespace App\Support\Shipping;

use App\Models\Order;
use Illuminate\Support\Str;

/** Nomor resi internal (dibuat otomatis saat pesanan dikirim, tidak diketik manual) & tautan lacak per kurir. */
final class Waybill
{
    /** Tanpa karakter yang mudah tertukar (0/O, 1/I). */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Contoh: TCR251201-K7M2QX — tanggal (WIB) + 6 karakter acak, unik di semua pesanan. */
    public static function generate(): string
    {
        do {
            $rand = '';
            for ($i = 0; $i < 6; $i++) {
                $rand .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = 'TCR'.now('Asia/Jakarta')->format('ymd').'-'.$rand;
        } while (Order::withoutGlobalScopes()->where('tracking_number', $code)->exists());

        return $code;
    }

    /**
     * Tautan lacak di situs kurir dari templat per kurir (SHIPPING_TRACK_URLS, JSON {"JNE":"https://…{resi}…"}).
     * Null bila templat kurir itu belum diisi atau bukan https — tautan tidak pernah ditebak.
     */
    public static function trackUrl(?string $courier, ?string $awb): ?string
    {
        $tpl = $courier ? (config('services.shipping.track_urls')[$courier] ?? null) : null;
        if (! $awb || ! is_string($tpl) || ! str_starts_with($tpl, 'https://') || ! str_contains($tpl, '{resi}')) {
            return null;
        }

        return Str::replace('{resi}', rawurlencode($awb), $tpl);
    }
}
