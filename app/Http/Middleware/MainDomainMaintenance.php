<?php

namespace App\Http\Middleware;

use App\Models\PlatformSetting;
use App\Support\SiteMaintenance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mode maintenance HANYA untuk domain utama ({base} dan www.{base}). Subdomain (app., panel., wbh., tap., status.,
 * workspace) tidak pernah tersentuh. Webhook (alamat lama gateway pembayaran di domain utama), health check, dan
 * berhenti-berlangganan tetap berjalan agar tidak ada pembayaran/email yang gagal selama maintenance.
 */
class MainDomainMaintenance
{
    // robots.txt harus tetap 200: balasan 5xx dibaca Google sebagai "semua dilarang" dan menghentikan crawl
    private const PASS = ['up', 'webhooks/*', 'unsubscribe', 'robots.txt', 'sitemap.xml'];

    public function handle(Request $request, Closure $next): Response
    {
        $base = (string) config('tapcard.base_domain');
        if (! in_array($request->getHost(), [$base, 'www.'.$base], true) || $request->is(self::PASS)) {
            return $next($request);
        }
        // database bermasalah tidak boleh menjatuhkan situs lewat middleware ini
        $m = rescue(fn () => SiteMaintenance::active(), null, false);
        if (! $m) {
            return $next($request);
        }

        $until = $m['until'] ? Carbon::parse($m['until']) : null;
        $message = $m['message'] !== '' ? $m['message'] : 'Kami sedang melakukan pemeliharaan sistem. Mohon kembali beberapa saat lagi.';
        $headers = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'] + ($until ? ['Retry-After' => (string) max(60, now()->diffInSeconds($until, false))] : ['Retry-After' => '900']);

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => ['code' => 'maintenance', 'message' => $message]], 503, $headers);
        }

        return response()->view('maintenance', [
            'brand' => rescue(fn () => PlatformSetting::get('brand.name', 'TapCard'), 'TapCard', false),
            'message' => $message,
            'until' => $until?->timezone('Asia/Jakarta'),
            'since' => $m['since'] ? Carbon::parse($m['since']) : null,
            'statusUrl' => $request->getScheme().'://status.'.$base.($request->getPort() && ! in_array($request->getPort(), [80, 443], true) ? ':'.$request->getPort() : ''),
        ], 503, $headers);
    }
}
