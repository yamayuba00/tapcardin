<?php

namespace App\Support;

use App\Models\ClientError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Menyimpan laporan error dari browser: dikelompokkan, dibatasi ukurannya, tanpa data pribadi (query/ID dibuang dari path). */
final class ClientErrors
{
    /** /orders/01M8S4G9P14PADJ33GKNB621TC?paid=1 → /orders/:id */
    public static function normalizePath(string $path): string
    {
        $path = (string) parse_url($path, PHP_URL_PATH);
        $path = preg_replace('~/[0-9A-HJKMNP-TV-Z]{26}(?=/|$)~i', '/:id', $path); // ULID
        $path = preg_replace('~/[0-9a-f]{8}-[0-9a-f-]{27,}(?=/|$)~i', '/:id', $path); // UUID
        $path = preg_replace('~/\d{2,}(?=/|$)~', '/:id', $path);

        return mb_substr($path ?: '/', 0, 200);
    }

    public static function record(Request $r, string $app): void
    {
        $data = $r->validate([
            'message' => ['required', 'string', 'max:1000'],
            'stack' => ['nullable', 'string', 'max:6000'],
            'path' => ['nullable', 'string', 'max:300'],
        ]);
        $message = mb_substr(preg_replace('/\s+/', ' ', $data['message']), 0, 300);
        $stack = isset($data['stack']) ? mb_substr(preg_replace('~https?://[^/\s]+~', '', $data['stack']), 0, 2000) : null;
        $path = self::normalizePath($data['path'] ?? '/');
        $firstFrame = $stack ? (preg_split('/\R/', $stack)[1] ?? '') : '';
        $fingerprint = sha1($app.'|'.$message.'|'.trim($firstFrame).'|'.$path);

        DB::transaction(function () use ($fingerprint, $app, $message, $stack, $path, $r) {
            $row = ClientError::where('fingerprint', $fingerprint)->lockForUpdate()->first();
            if ($row) {
                // muncul lagi setelah ditandai selesai = regresi → dibuka kembali
                $row->update(['count' => $row->count + 1, 'last_seen_at' => now(), 'resolved_at' => null]);

                return;
            }
            ClientError::create([
                'fingerprint' => $fingerprint, 'app' => $app, 'message' => $message, 'stack' => $stack, 'path' => $path,
                'user_agent' => mb_substr((string) $r->userAgent(), 0, 160) ?: null, 'first_seen_at' => now(), 'last_seen_at' => now(),
            ]);
        });
    }
}
