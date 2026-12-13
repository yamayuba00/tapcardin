<?php

namespace App\Support\Mobile;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Amplop JSON API aplikasi native `{data, meta?}` + ETag untuk GET: klien mengirim `If-None-Match` dan mendapat
 * 304 tanpa badan bila `data` tidak berubah (hemat kuota & baterai). `meta` tidak ikut dihitung (mis. server_time).
 */
final class MobileResponse
{
    public static function json(Request $request, array $data, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['data' => $data] + ($meta ? ['meta' => $meta] : []);
        $res = response()->json($payload, $status);
        if (! $request->isMethodSafe()) {
            return $res->header('Cache-Control', 'no-store');
        }
        $etag = '"'.substr(hash('xxh3', json_encode($data)), 0, 16).'"';
        $res->header('Cache-Control', 'private, no-cache')->setEtag(trim($etag, '"'));
        $res->isNotModified($request); // mengubah respons menjadi 304 kosong bila ETag cocok

        return $res;
    }
}
