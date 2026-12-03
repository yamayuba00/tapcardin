<?php

namespace App\Support;

use App\Exceptions\ApiError;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Saklar pemesanan kartu fisik (keranjang, checkout, pesanan baru, bayar pesanan) dari panel. Bawaannya BUKA.
 * Saat ditutup, pesanan yang sudah ada tetap bisa dilihat/dibatalkan; kartu digital online tidak terpengaruh.
 */
final class CardOrdering
{
    public const KEY = 'feature.card_ordering';

    private const CACHE = 'card-ordering';

    public const DEFAULT_MESSAGE = 'Pemesanan kartu fisik sedang ditutup sementara. Kartu digital online tetap bisa dipakai seperti biasa.';

    /** @return array{open:bool, message:string, since:?string} */
    public static function state(): array
    {
        $raw = Cache::remember(self::CACHE, 10, fn () => (array) PlatformSetting::get(self::KEY, []));
        $open = (bool) ($raw['open'] ?? true);

        return [
            'open' => $open,
            'message' => $open ? '' : (trim((string) ($raw['message'] ?? '')) ?: self::DEFAULT_MESSAGE),
            'since' => $open ? null : ($raw['since'] ?? null),
        ];
    }

    public static function open(): bool
    {
        return self::state()['open'];
    }

    public static function ensureOpen(): void
    {
        $s = self::state();
        if (! $s['open']) {
            throw new ApiError('card_ordering_closed', $s['message'], 503);
        }
    }

    public static function save(bool $open, ?string $message, ?int $by): array
    {
        $before = self::state();
        $state = [
            'open' => $open,
            'message' => $open ? '' : trim((string) $message),
            'since' => $open ? null : ($before['open'] ? now()->toIso8601String() : $before['since']),
        ];
        PlatformSetting::put(self::KEY, $state, $by);
        Cache::forget(self::CACHE);

        return $state;
    }
}
