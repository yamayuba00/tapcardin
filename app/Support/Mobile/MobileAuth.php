<?php

namespace App\Support\Mobile;

use App\Models\MobileToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Token login aplikasi native. Bentuk `tcm_` + 48 karakter acak; hanya hash SHA-256 yang disimpan (kebocoran database tidak
 * membocorkan token). Berlaku 90 hari, diperpanjang otomatis saat dipakai (sliding) — pengguna aktif tidak perlu masuk ulang.
 */
final class MobileAuth
{
    public const PREFIX = 'tcm_';

    public const TTL_DAYS = 90;

    /** Perpanjang bila sisa masa berlaku kurang dari ini (hari); last_used_at ditulis paling sering sekali per 10 menit. */
    public const RENEW_WHEN_DAYS = 60;

    public const MAX_DEVICES = 10;

    /** \return array{token: string, row: MobileToken} token polos hanya ada di sini (tidak bisa dibaca lagi) */
    public static function issue(User $user, ?string $device = null, ?string $platform = null, ?string $appVersion = null, ?string $deviceId = null): array
    {
        // batasi perangkat aktif: yang terlama dicabut
        $active = MobileToken::where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())->orderBy('last_used_at')->orderBy('id')->get();
        $active->take(max(0, $active->count() - (self::MAX_DEVICES - 1)))->each->update(['revoked_at' => now()]);

        $plain = self::PREFIX.Str::random(48);
        $row = MobileToken::create([
            'user_id' => $user->id, 'token_hash' => self::hash($plain), 'device_name' => $device ? mb_substr($device, 0, 80) : null, 'device_id' => $deviceId,
            'platform' => in_array($platform, ['ios', 'android'], true) ? $platform : null, 'app_version' => $appVersion ? mb_substr($appVersion, 0, 20) : null,
            'last_used_at' => now(), 'expires_at' => now()->addDays(self::TTL_DAYS),
        ]);

        return ['token' => $plain, 'row' => $row];
    }

    public static function find(string $plain): ?MobileToken
    {
        if (! str_starts_with($plain, self::PREFIX) || strlen($plain) !== strlen(self::PREFIX) + 48) {
            return null;
        }
        $row = MobileToken::with('user')->where('token_hash', self::hash($plain))->first();

        return $row && $row->isActive() && $row->user ? $row : null;
    }

    /** Catat pemakaian (hemat tulis) dan perpanjang masa berlaku bila sudah mendekati habis. */
    public static function touch(MobileToken $row, ?string $appVersion = null, ?string $deviceId = null): void
    {
        $changes = [];
        if ($row->last_used_at === null || $row->last_used_at->lt(now()->subMinutes(10))) {
            $changes['last_used_at'] = now();
        }
        if ($row->expires_at->lt(now()->addDays(self::RENEW_WHEN_DAYS))) {
            $changes['expires_at'] = now()->addDays(self::TTL_DAYS);
        }
        if ($appVersion && $row->app_version !== $appVersion) {
            $changes['app_version'] = mb_substr($appVersion, 0, 20);
        }
        if ($deviceId && $row->device_id !== $deviceId) {
            $changes['device_id'] = $deviceId;
        }
        if ($changes) {
            $row->forceFill($changes)->saveQuietly();
        }
    }

    /** Header X-Device-Id yang sah (8–64 karakter A-Za-z0-9._-); tidak sah / kosong = null (diabaikan). */
    public static function deviceId(?Request $request): ?string
    {
        $v = $request?->header('X-Device-Id');

        return is_string($v) && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $v) === 1 ? $v : null;
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** true bila versi aplikasi di bawah minimum yang ditetapkan (config tapcard.mobile.min_version). Versi tak dikenal = lolos. */
    public static function outdated(?string $version): bool
    {
        $min = (string) config('tapcard.mobile.min_version');

        return $min !== '' && $version !== null && preg_match('/^\d+(\.\d+){0,2}/', $version) === 1 && version_compare($version, $min, '<');
    }
}
