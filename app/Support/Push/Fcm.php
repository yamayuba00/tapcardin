<?php

namespace App\Support\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pengirim push lewat Firebase Cloud Messaging HTTP v1 (Android langsung; iOS lewat FCM dengan kunci APNs yang diunggah di Firebase).
 * Kredensial: akun layanan (service account) Firebase — FCM_CREDENTIALS = path berkas JSON, atau isi JSON-nya (boleh base64).
 * Tanpa kredensial, semua pengiriman dilewati diam-diam (fitur mati, bukan galat).
 */
final class Fcm
{
    public const OK = 'ok';

    /** Token mati (aplikasi dihapus / token kedaluwarsa): hapus dari perangkat, jangan coba lagi. */
    public const INVALID = 'invalid';

    /** Gangguan sementara (jaringan, 5xx, 429): boleh diulang. */
    public const RETRY = 'retry';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public static function credentials(): ?array
    {
        $raw = trim((string) config('tapcard.push.fcm_credentials'));
        if ($raw === '') {
            return null;
        }
        if (! str_starts_with($raw, '{')) {
            $raw = is_file($raw) ? (string) file_get_contents($raw) : (string) base64_decode($raw, true);
        }
        $c = json_decode($raw, true);

        return is_array($c) && ! empty($c['client_email']) && ! empty($c['private_key']) && ! empty($c['project_id']) ? $c : null;
    }

    public static function enabled(): bool
    {
        return self::credentials() !== null;
    }

    /** @param  array<string,string>  $data */
    public static function send(string $deviceToken, string $title, string $body, array $data = []): string
    {
        $c = self::credentials();
        if (! $c) {
            return self::OK;
        }
        try {
            $res = Http::withToken(self::accessToken($c))->timeout(8)->acceptJson()
                ->post("https://fcm.googleapis.com/v1/projects/{$c['project_id']}/messages:send", ['message' => [
                    'token' => $deviceToken,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map('strval', $data),
                    'android' => ['priority' => 'high'],
                    'apns' => ['headers' => ['apns-priority' => '10']],
                ]]);
        } catch (\Throwable) {
            return self::RETRY;
        }
        if ($res->successful()) {
            return self::OK;
        }
        $status = (string) $res->json('error.status');
        if ($res->status() === 404 || in_array($status, ['UNREGISTERED', 'INVALID_ARGUMENT', 'SENDER_ID_MISMATCH'], true)) {
            return self::INVALID;
        }
        if ($res->status() === 401) {
            Cache::forget('fcm:access-token'); // token OAuth kedaluwarsa lebih awal: ambil baru pada percobaan berikutnya
        }

        return self::RETRY;
    }

    private static function accessToken(array $c): string
    {
        return Cache::remember('fcm:access-token', 3000, function () use ($c) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64((string) json_encode([
                'iss' => $c['client_email'], 'scope' => self::SCOPE, 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $sig, $c['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Kunci akun layanan FCM tidak valid.');
            }
            $res = Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($sig),
            ]);
            $token = $res->json('access_token');
            if (! $token) {
                throw new RuntimeException('Gagal mengambil token akses FCM.');
            }

            return $token;
        });
    }
}
