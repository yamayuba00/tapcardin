<?php

namespace App\Support\Analytics;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Analitik lanjutan (Pro+): ringkasan harian per kartu per dimensi di `card_daily_dims`, diperbarui saat tap / klik
 * dicatat (satu UPSERT per kejadian). Halaman analitik hanya membaca ringkasan ini, tidak pernah tabel mentah.
 *
 * Sumber kunjungan (`channel`): nfc (tap chip), qr (QR statis & dinamis), link (tautan dibagikan / @nama),
 * code (kode pendek), app (Mode Reader), direct (dibuka langsung, mis. domain sendiri / tautan tanpa penanda).
 */
final class CardDims
{
    public const DIMS = ['channel', 'device', 'city', 'utm_source', 'utm_medium', 'utm_campaign', 'click'];

    public const CHANNELS = ['nfc', 'qr', 'link', 'code', 'app', 'direct'];

    /** Nilai UTM: hanya huruf, angka, spasi, titik, garis bawah, minus, plus — sisanya dibuang; ≤ 60 karakter. */
    public static function utm(mixed $v): ?string
    {
        if (! is_string($v)) {
            return null;
        }
        $v = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N} ._+\-]+/u', '', $v)));
        $v = mb_substr(mb_strtolower($v), 0, 60);

        return $v === '' ? null : $v;
    }

    /** @return array{utm_source:?string, utm_medium:?string, utm_campaign:?string} */
    public static function utmFrom(Request $request): array
    {
        return [
            'utm_source' => self::utm($request->query('utm_source')),
            'utm_medium' => self::utm($request->query('utm_medium')),
            'utm_campaign' => self::utm($request->query('utm_campaign')),
        ];
    }

    /**
     * Sumber kunjungan dari `?src=` + penanda chip (`?k=`). Tanpa penanda: kartu digital (tanpa chip) = direct,
     * kartu fisik = nfc (chip lama tidak membawa `k`).
     */
    public static function channel(?string $src, bool $chipKey, bool $digital): string
    {
        return match ($src) {
            'qr', 'dynamic_qr' => 'qr',
            'link' => 'link',
            'code' => 'code',
            'app' => 'app',
            'nfc' => 'nfc',
            'direct' => 'direct',
            default => $chipKey ? 'nfc' : ($digital ? 'direct' : 'nfc'),
        };
    }

    /** @param  array<string, ?string>  $values  dimensi → kunci (null dilewati) */
    public static function add(int $tenantId, int $cardId, CarbonInterface $at, array $values): void
    {
        $date = $at->copy()->timezone('Asia/Jakarta')->toDateString();
        $rows = [];
        foreach ($values as $dim => $key) {
            if ($key === null || $key === '' || ! in_array($dim, self::DIMS, true)) {
                continue;
            }
            $rows[] = ['card_id' => $cardId, 'date' => $date, 'dim' => $dim, 'key' => mb_substr($key, 0, 80), 'tenant_id' => $tenantId, 'n' => 1];
        }
        if (! $rows) {
            return;
        }
        DB::table('card_daily_dims')->upsert($rows, ['card_id', 'date', 'dim', 'key'], ['n' => DB::raw('card_daily_dims.n + excluded.n')]);
    }
}
