<?php

namespace App\Http\Middleware;

use App\Support\Mobile\MobileAuth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplikasi native memakai `Authorization: Bearer tcm_…` (bukan cookie sesi). Token yang sah memasang pengguna ke guard `web`,
 * sehingga SELURUH API workspace yang sudah ada (/api/*) bekerja tanpa perubahan — izin, tenant, dan paket sama persis.
 * Permintaan bertoken tidak memakai sesi (driver array → tidak ada baris `sessions`) dan tidak butuh CSRF (lihat PreventRequestForgery).
 * `X-App-Version` di bawah minimum → 426 agar aplikasi memaksa pembaruan.
 */
class AuthenticateMobileToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = (string) $request->bearerToken();
        if ($bearer === '' || ! str_starts_with($bearer, MobileAuth::PREFIX)) {
            return $next($request);
        }
        $version = $request->header('X-App-Version');
        if (MobileAuth::outdated($version)) {
            return response()->json(['error' => ['code' => 'upgrade_required', 'message' => 'Versi aplikasi sudah terlalu lama. Perbarui aplikasi TapCard.']], 426);
        }
        $row = MobileAuth::find($bearer);
        if (! $row) {
            return response()->json(['error' => ['code' => 'invalid_token', 'message' => 'Sesi aplikasi berakhir. Silakan masuk lagi.']], 401);
        }
        if ($row->user->isBlocked()) {
            return response()->json(['error' => ['code' => 'blocked', 'message' => 'Akun ini diblokir. Hubungi support TapCard.']], 401);
        }
        $deviceId = MobileAuth::deviceId($request);
        MobileAuth::touch($row, $version, $deviceId);

        config(['session.driver' => 'array']); // tanpa tulis sesi database per permintaan
        Auth::guard('web')->setUser($row->user);
        $request->attributes->set('mobile_token', $row);
        $request->attributes->set('device_id', $deviceId ?? $row->device_id);

        return $next($request);
    }
}
