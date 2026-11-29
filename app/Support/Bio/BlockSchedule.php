<?php

namespace App\Support\Bio;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Jadwal tampil blok bio (Pro+). Pemilik mengisi jam lokal WIB (`YYYY-MM-DDTHH:MM`); disimpan sebagai timestamptz.
 * Ditegakkan di server saat halaman publik dibangun (PublicProfile, formulir, redirect klik): blok di luar jadwal
 * tidak pernah dikirim ke pengunjung.
 */
final class BlockSchedule
{
    public const FORMAT = 'Y-m-d\TH:i';

    /** Jam lokal WIB → waktu (null bila kosong). @throws ValidationException */
    public static function parse(mixed $value, string $key): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = is_string($value) ? trim($value) : '';
        $at = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $raw) ? CarbonImmutable::createFromFormat('!'.self::FORMAT, $raw, BioBlocks::TIMEZONE) : null;
        if (! $at || $at->format(self::FORMAT) !== $raw || $at->year < 2000 || $at->year > 2100) {
            throw ValidationException::withMessages([$key => 'Isi tanggal & jam yang valid.']);
        }

        return $at;
    }

    /** Waktu → isian editor (WIB). */
    public static function local(?CarbonInterface $at): ?string
    {
        return $at?->copy()->timezone(BioBlocks::TIMEZONE)->format(self::FORMAT);
    }

    /** Blok tampil sekarang? `from` / `until` = ISO 8601 atau null. */
    public static function live(array $block, ?CarbonInterface $now = null): bool
    {
        $now ??= now();
        $from = $block['from'] ?? null;
        $until = $block['until'] ?? null;

        return ($from === null || $now->gte(CarbonImmutable::parse($from))) && ($until === null || $now->lt(CarbonImmutable::parse($until)));
    }

    /** @param  list<array>|null  $blocks */
    public static function filter(?array $blocks, ?CarbonInterface $now = null): ?array
    {
        return $blocks === null ? null : array_values(array_filter($blocks, fn ($b) => self::live($b, $now)));
    }
}
